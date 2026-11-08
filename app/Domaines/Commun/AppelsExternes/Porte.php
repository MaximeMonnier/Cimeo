<?php

namespace App\Domaines\Commun\AppelsExternes;

use Closure;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use JsonException;
use LogicException;
use Saloon\CachePlugin\Traits\HasCaching;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Exceptions\Request\RequestException;
use Saloon\Http\Connector;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Throwable;
use TypeError;

/**
 * Seule porte du code réécrit vers les services extérieurs (ADR-011, règle 2 de l'ADR-010).
 */
#[Singleton]
final class Porte
{
    private const INTERMEDIAIRE_LIMITE = 'appels-externes-limite';

    private const PAUSE_MAX_MS = 60_000;

    private bool $appelsRefuses = false;

    public function __construct(private readonly LimiteDebit $limite) {}

    /**
     * Pendant le calcul, tout envoi est refusé par une EchecAppelExterne, sans partir.
     *
     * @template T
     *
     * @param  Closure(): T  $calcul
     * @return T
     */
    public function sansAppels(Closure $calcul): mixed
    {
        $avant = $this->appelsRefuses;
        $this->appelsRefuses = true;

        try {
            return $calcul();
        } finally {
            $this->appelsRefuses = $avant;
        }
    }

    /**
     * @param  non-empty-list<string>  $champsAttendus  champs du corps JSON, en notation pointée
     * @param  list<int>  $statutsIntrouvable
     *
     * @throws EchecAppelExterne
     */
    public function envoyer(
        string $service,
        Connector $connecteur,
        Request $requete,
        array $champsAttendus,
        array $statutsIntrouvable = [404],
    ): ReponseExterne {
        if ($this->appelsRefuses) {
            throw $this->echec($service, null, 'appel refusé pendant une comparaison');
        }

        $declaration = config("appels_externes.services.{$service}");

        if (! is_array($declaration)) {
            throw new LogicException("Service extérieur non déclaré : {$service}.");
        }

        if ($champsAttendus === []) {
            throw new LogicException("Aucun champ attendu pour le service {$service} : la forme de la réponse ne serait pas contrôlée.");
        }

        if ($this->dejaPassee($requete)) {
            throw new LogicException('Cette requête est déjà passée par la porte : en créer une nouvelle.');
        }

        $this->couperLeCache($connecteur);
        $this->couperLeCache($requete);

        // Posé sur la requête : le connecteur, réutilisé d'un appel à l'autre, ne garde rien d'un service.
        $requete->middleware()->onRequest(function () use ($service, $declaration): void {
            $this->limite->attendre($service, $declaration['par_minute']);
        }, self::INTERMEDIAIRE_LIMITE);

        $requete->tries = $declaration['envois'];
        $requete->throwOnMaxTries = false;

        try {
            $reponse = $connecteur->send($requete, handleRetry: $this->relance($declaration['pause_ms']));
        } catch (FatalRequestException $erreur) {
            throw $this->echec($service, null, 'réseau', $erreur);
        }

        return $this->controler($service, $reponse, $champsAttendus, $statutsIntrouvable);
    }

    private function dejaPassee(Request $requete): bool
    {
        foreach ($requete->middleware()->getRequestPipeline()->getPipes() as $intermediaire) {
            if ($intermediaire->name === self::INTERMEDIAIRE_LIMITE) {
                return true;
            }
        }

        return false;
    }

    private function couperLeCache(Connector|Request $objet): void
    {
        if (in_array(HasCaching::class, class_uses_recursive($objet), true)) {
            $objet->disableCaching();
        }
    }

    private function relance(int $pauseMs): Closure
    {
        $essai = 0;

        return function (Throwable $erreur) use ($pauseMs, &$essai): bool {
            if (! $this->aRelancer($erreur)) {
                return false;
            }

            $essai++;
            Sleep::for($this->pause($erreur, $pauseMs, $essai))->milliseconds();

            return true;
        };
    }

    private function aRelancer(Throwable $erreur): bool
    {
        if ($erreur instanceof FatalRequestException) {
            return true;
        }

        return $erreur instanceof RequestException
            && ($erreur->getStatus() === 429 || $erreur->getStatus() >= 500);
    }

    private function pause(Throwable $erreur, int $pauseMs, int $essai): int
    {
        $pause = $pauseMs * 2 ** ($essai - 1);

        if ($erreur instanceof RequestException && $erreur->getStatus() === 429) {
            $attente = $erreur->getResponse()->header('Retry-After');

            if (is_numeric($attente)) {
                $pause = max($pause, (int) $attente * 1000);
            }
        }

        return min($pause, self::PAUSE_MAX_MS);
    }

    /**
     * @param  list<string>  $champsAttendus
     * @param  list<int>  $statutsIntrouvable
     */
    private function controler(
        string $service,
        Response $reponse,
        array $champsAttendus,
        array $statutsIntrouvable,
    ): ReponseExterne {
        $statut = $reponse->status();
        $corps = $reponse->successful() ? $this->corpsAttendu($reponse, $champsAttendus) : null;

        if ($corps !== null) {
            return new ReponseExterne($statut, $corps, false);
        }

        if (in_array($statut, $statutsIntrouvable, true)) {
            return new ReponseExterne($statut, [], true);
        }

        throw $this->echec($service, $statut, $reponse->successful() ? 'mal formée' : 'refusée');
    }

    /**
     * @param  list<string>  $champsAttendus
     * @return array<array-key, mixed>|null null : corps non JSON, ou champ attendu absent
     */
    private function corpsAttendu(Response $reponse, array $champsAttendus): ?array
    {
        try {
            $corps = $reponse->json();
        } catch (JsonException|TypeError) {
            // TypeError : Saloon range le JSON décodé dans une propriété typée tableau, qu'un scalaire fait échouer.
            return null;
        }

        return Arr::has($corps, $champsAttendus) ? $corps : null;
    }

    private function echec(string $service, ?int $statut, string $motif, ?Throwable $precedente = null): EchecAppelExterne
    {
        Log::warning('Appel externe en échec', ['service' => $service, 'statut' => $statut, 'motif' => $motif]);

        return new EchecAppelExterne($service, $statut, $motif, $precedente);
    }
}
