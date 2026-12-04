<?php

namespace App\Domaines\Commun\AppelsExternes;

use Closure;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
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
     * @param  bool  $champsOmissibles  vrai : l'API omet un champ dont la liste est vide, tout JSON qui se
     *                                  décode en tableau est accepté, vide compris (l'INPI rend `[]` pour une
     *                                  entreprise sans document : 77 réponses sur 791 de la mesure de #470),
     *                                  et `$champsAttendus` ne fait que nommer ce que l'appelant lit ; un
     *                                  corps vide ou qui n'est pas du JSON reste refusé
     *
     * @throws EchecAppelExterne
     */
    public function envoyer(
        string $service,
        Connector $connecteur,
        Request $requete,
        array $champsAttendus,
        array $statutsIntrouvable = [404],
        bool $champsOmissibles = false,
    ): ReponseExterne {
        $declaration = $this->declaration($service);

        if ($champsAttendus === []) {
            throw new LogicException("Aucun champ attendu pour le service {$service} : la forme de la réponse ne serait pas contrôlée.");
        }

        $reponse = $this->expedier($service, $declaration, $connecteur, $requete);

        return $this->controler($service, $reponse, $champsAttendus, $statutsIntrouvable, $champsOmissibles);
    }

    /**
     * Écrit le corps de la réponse dans `$chemin`, lu en flux : d'abord dans `$chemin.partiel`,
     * renommé seulement si le statut est réussi, le type accepté et la taille juste. Un fichier
     * annoncé doit exister : un 404 est un échec, comme tout autre refus.
     *
     * @param  non-empty-list<string>  $typesAcceptes  types de média du `Content-Type`, sans paramètre
     *
     * @throws EchecAppelExterne
     */
    public function telecharger(
        string $service,
        Connector $connecteur,
        Request $requete,
        string $chemin,
        array $typesAcceptes,
    ): void {
        $declaration = $this->declaration($service);

        if ($typesAcceptes === []) {
            throw new LogicException("Aucun type accepté pour le service {$service} : la forme du fichier ne serait pas contrôlée.");
        }

        $requete->config()->add('stream', true);
        $reponse = $this->expedier($service, $declaration, $connecteur, $requete);
        $statut = $reponse->status();

        if (! $reponse->successful()) {
            throw $this->echec($service, $statut, 'refusée');
        }

        if (! in_array($this->type($reponse), $typesAcceptes, true)) {
            throw $this->echec($service, $statut, 'type non accepté');
        }

        $this->ecrire($service, $reponse, $chemin);
    }

    /**
     * Corps d'une page servie en texte (HTML, XML), pour un service sans API JSON : rendu si le
     * statut est réussi, le type accepté et le corps non vide ; null pour un statut déclaré
     * introuvable ; tout le reste est un échec.
     *
     * @param  non-empty-list<string>  $typesAcceptes  types de média du `Content-Type`, sans paramètre
     * @param  list<int>  $statutsIntrouvable
     *
     * @throws EchecAppelExterne
     */
    public function lireTexte(
        string $service,
        Connector $connecteur,
        Request $requete,
        array $typesAcceptes,
        array $statutsIntrouvable = [404],
    ): ?string {
        $declaration = $this->declaration($service);

        if ($typesAcceptes === []) {
            throw new LogicException("Aucun type accepté pour le service {$service} : la forme de la page ne serait pas contrôlée.");
        }

        $reponse = $this->expedier($service, $declaration, $connecteur, $requete);
        $statut = $reponse->status();

        if (! $reponse->successful()) {
            if (in_array($statut, $statutsIntrouvable, true)) {
                return null;
            }

            throw $this->echec($service, $statut, 'refusée');
        }

        if (! in_array($this->type($reponse), $typesAcceptes, true)) {
            throw $this->echec($service, $statut, 'type non accepté');
        }

        $corps = $reponse->body();

        if (trim($corps) === '') {
            throw $this->echec($service, $statut, 'vide');
        }

        return $corps;
    }

    private function type(Response $reponse): string
    {
        return strtolower(trim(explode(';', $reponse->getPsrResponse()->getHeaderLine('Content-Type'))[0]));
    }

    /**
     * @return array{par_minute: int, envois: int, pause_ms: int, espacement_ms?: int, pause_refus_ms?: int, frontal?: string}
     */
    private function declaration(string $service): array
    {
        if ($this->appelsRefuses) {
            throw $this->echec($service, null, 'appel refusé pendant une comparaison');
        }

        if (! LimiteDebit::appelsActifs()) {
            throw $this->echec($service, null, LimiteDebit::MOTIF_APPELS_COUPES);
        }

        $declaration = config("appels_externes.services.{$service}");

        if (! is_array($declaration)) {
            throw new LogicException("Service extérieur non déclaré : {$service}.");
        }

        if (isset($declaration['frontal']) && ! is_int(config("appels_externes.frontaux.{$declaration['frontal']}.par_minute"))) {
            throw new LogicException("Frontal non déclaré : {$declaration['frontal']}, pour le service {$service}.");
        }

        return $declaration;
    }

    /**
     * @param  array{par_minute: int, envois: int, pause_ms: int, espacement_ms?: int, pause_refus_ms?: int, frontal?: string}  $declaration
     *
     * @throws EchecAppelExterne
     */
    private function expedier(string $service, array $declaration, Connector $connecteur, Request $requete): Response
    {
        if ($this->dejaPassee($requete)) {
            throw new LogicException('Cette requête est déjà passée par la porte : en créer une nouvelle.');
        }

        $this->couperLeCache($connecteur);
        $this->couperLeCache($requete);

        // Posé sur la requête : le connecteur, réutilisé d'un appel à l'autre, ne garde rien d'un service.
        $limites = LimiteDebit::limites($service, $declaration);
        $requete->middleware()->onRequest(function () use ($service, $limites): void {
            if (! $this->limite->attendre($limites)) {
                throw $this->echec($service, null, 'limite de débit atteinte');
            }
        }, self::INTERMEDIAIRE_LIMITE);

        $requete->tries = $declaration['envois'];
        $requete->throwOnMaxTries = false;

        try {
            return $connecteur->send($requete, handleRetry: $this->relance($declaration['pause_ms'], (int) ($declaration['pause_refus_ms'] ?? 0)));
        } catch (FatalRequestException $erreur) {
            throw $this->echec($service, null, 'réseau', $erreur);
        }
    }

    /**
     * Un corps vide, plus court que son `Content-Length` ou coupé en cours de lecture ne laisse
     * aucun fichier, ni partiel ni final.
     *
     * @throws EchecAppelExterne
     */
    private function ecrire(string $service, Response $reponse, string $chemin): void
    {
        $partiel = $chemin.'.partiel';
        $statut = $reponse->status();

        try {
            File::ensureDirectoryExists(dirname($chemin));
            $reponse->saveBodyToFile($partiel);
        } catch (Throwable $erreur) {
            File::delete($partiel);

            throw $this->echec($service, $statut, 'interrompue', $erreur);
        }

        $taille = (int) filesize($partiel);
        $annoncee = $reponse->getPsrResponse()->getHeaderLine('Content-Length');

        if ($taille === 0 || (is_numeric($annoncee) && (int) $annoncee !== $taille)) {
            File::delete($partiel);

            throw $this->echec($service, $statut, $taille === 0 ? 'vide' : 'incomplète');
        }

        // Un renommage refusé lève une ErrorException (gestionnaire d'erreurs de Laravel), qui remonte telle quelle.
        File::move($partiel, $chemin);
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

    /**
     * Une pause plus longue que l'attente permise (requête web) n'est pas prise : pas de relance.
     * `$pauseRefusMs`, plancher de la pause après un 429, ne vaut que sans attente bornée (tâche,
     * job) : une requête web garde la pause doublée, qu'elle peut encore prendre.
     */
    private function relance(int $pauseMs, int $pauseRefusMs): Closure
    {
        $essai = 0;

        return function (Throwable $erreur) use ($pauseMs, $pauseRefusMs, &$essai): bool {
            if (! $this->aRelancer($erreur)) {
                return false;
            }

            $essai++;
            $permise = $this->limite->attentePermise();
            $pause = $this->pause($erreur, $pauseMs, $essai, $permise === null ? $pauseRefusMs : 0);

            if ($permise !== null && $pause > $permise * 1000) {
                return false;
            }

            Sleep::for($pause)->milliseconds();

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

    private function pause(Throwable $erreur, int $pauseMs, int $essai, int $pauseRefusMs): int
    {
        $pause = $pauseMs * 2 ** ($essai - 1);

        if ($erreur instanceof RequestException && $erreur->getStatus() === 429) {
            $pause = max($pause, $pauseRefusMs);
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
        bool $champsOmissibles,
    ): ReponseExterne {
        $statut = $reponse->status();
        $corps = $reponse->successful() ? $this->corpsAttendu($reponse, $champsAttendus, $champsOmissibles) : null;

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
    private function corpsAttendu(Response $reponse, array $champsAttendus, bool $champsOmissibles): ?array
    {
        // Saloon décode un corps vide en `[]` : sans ce refus, une réponse vide passerait pour une liste vide.
        if (trim($reponse->body()) === '') {
            return null;
        }

        try {
            $corps = $reponse->json();
        } catch (JsonException|TypeError) {
            // TypeError : Saloon range le JSON décodé dans une propriété typée tableau, qu'un scalaire fait échouer.
            return null;
        }

        return $champsOmissibles || Arr::has($corps, $champsAttendus) ? $corps : null;
    }

    private function echec(string $service, ?int $statut, string $motif, ?Throwable $precedente = null): EchecAppelExterne
    {
        Log::warning('Appel externe en échec', ['service' => $service, 'statut' => $statut, 'motif' => $motif]);

        return new EchecAppelExterne($service, $statut, $motif, $precedente);
    }
}
