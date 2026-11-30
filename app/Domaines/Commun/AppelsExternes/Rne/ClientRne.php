<?php

namespace App\Domaines\Commun\AppelsExternes\Rne;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;
use Closure;

/**
 * Lit les fiches et les documents du RNE par la porte des appels externes (ADR-011, ADR-015). Le
 * jeton vit dans l'objet, le temps d'un passage : jamais en cache ni en base (R80). Un 401
 * déclenche une reconnexion ; un second 401, ou une connexion refusée, lève `CoupureRne`.
 */
final class ClientRne
{
    public const SERVICE = 'rne';

    private ?string $jeton = null;

    public function __construct(private readonly Porte $porte) {}

    /**
     * @return array<array-key, mixed>|null la réponse entière, avec `formality.content` ; null : le RNE ignore ce SIREN
     *
     * @throws EchecAppelExterne
     * @throws CoupureRne
     */
    public function fiche(string $siren): ?array
    {
        return $this->avecReconnexion(function (RneConnecteur $connecteur) use ($siren): ?array {
            $reponse = $this->porte->envoyer(self::SERVICE, $connecteur, new LireEntreprise($siren, $this->jeton($connecteur)), [LireEntreprise::CHAMP_ATTENDU]);

            return $reponse->introuvable ? null : $reponse->corps;
        });
    }

    /**
     * @return array<array-key, mixed>|null la réponse entière, `bilans` absent quand l'entreprise n'en a aucun ; null : le RNE ignore ce SIREN
     *
     * @throws EchecAppelExterne
     * @throws CoupureRne
     */
    public function documents(string $siren): ?array
    {
        return $this->avecReconnexion(function (RneConnecteur $connecteur) use ($siren): ?array {
            $reponse = $this->porte->envoyer(
                self::SERVICE,
                $connecteur,
                new ListerDocuments($siren, $this->jeton($connecteur)),
                [ListerDocuments::CHAMP_BILANS],
                champsOmissibles: true,
            );

            if ($reponse->introuvable) {
                return null;
            }

            // Omise, la liste est vide ; présente, elle doit être une liste : autre chose est une réponse mal formée.
            $bilans = $reponse->corps[ListerDocuments::CHAMP_BILANS] ?? [];

            if (! is_array($bilans) || ! array_is_list($bilans)) {
                throw new EchecAppelExterne(self::SERVICE, $reponse->statut, 'mal formée');
            }

            return $reponse->corps;
        });
    }

    /**
     * Écrit le PDF d'un bilan dans `$chemin` ; un bilan annoncé qui n'existe pas (404) est un échec.
     *
     * @throws EchecAppelExterne
     * @throws CoupureRne
     */
    public function telecharger(string $bilanId, string $chemin): void
    {
        $this->avecReconnexion(function (RneConnecteur $connecteur) use ($bilanId, $chemin): null {
            $this->porte->telecharger(self::SERVICE, $connecteur, new TelechargerBilan($bilanId, $this->jeton($connecteur)), $chemin, TelechargerBilan::TYPES_ACCEPTES);

            return null;
        });
    }

    /**
     * Une requête ne passe qu'une fois par la porte : `$appel` en construit une neuve à chaque essai.
     *
     * @template T
     *
     * @param  Closure(RneConnecteur): T  $appel
     * @return T
     *
     * @throws EchecAppelExterne
     * @throws CoupureRne
     */
    private function avecReconnexion(Closure $appel): mixed
    {
        $connecteur = new RneConnecteur;

        try {
            return $appel($connecteur);
        } catch (EchecAppelExterne $erreur) {
            if ($erreur->statut !== 401) {
                throw $erreur;
            }
        }

        $this->jeton = null;

        try {
            return $appel($connecteur);
        } catch (EchecAppelExterne $erreur) {
            throw $erreur->statut === 401 ? new CoupureRne($erreur) : $erreur;
        }
    }

    /**
     * @throws EchecAppelExterne
     * @throws CoupureRne
     */
    private function jeton(RneConnecteur $connecteur): string
    {
        if ($this->jeton !== null) {
            return $this->jeton;
        }

        try {
            // Sans statut introuvable : une connexion qui répond 404 est un refus.
            $reponse = $this->porte->envoyer(self::SERVICE, $connecteur, new SeConnecter, [SeConnecter::CHAMP_ATTENDU], []);
        } catch (EchecAppelExterne $erreur) {
            throw in_array($erreur->statut, [401, 403], true) ? new CoupureRne($erreur) : $erreur;
        }

        $jeton = $reponse->corps[SeConnecter::CHAMP_ATTENDU];

        if (! is_string($jeton) || trim($jeton) === '') {
            throw new EchecAppelExterne(self::SERVICE, $reponse->statut, 'jeton absent de la réponse');
        }

        return $this->jeton = trim($jeton);
    }
}
