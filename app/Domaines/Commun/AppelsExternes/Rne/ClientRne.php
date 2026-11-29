<?php

namespace App\Domaines\Commun\AppelsExternes\Rne;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;

/**
 * Lit les fiches du RNE par la porte des appels externes (ADR-011, ADR-015). Le jeton vit dans
 * l'objet, le temps d'un passage : jamais en cache ni en base (R80). Un 401 déclenche une
 * reconnexion ; un second 401, ou une connexion refusée, lève `CoupureRne`.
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
        $connecteur = new RneConnecteur;

        try {
            return $this->lire($connecteur, $siren);
        } catch (EchecAppelExterne $erreur) {
            if ($erreur->statut !== 401) {
                throw $erreur;
            }
        }

        $this->jeton = null;

        try {
            return $this->lire($connecteur, $siren);
        } catch (EchecAppelExterne $erreur) {
            throw $erreur->statut === 401 ? new CoupureRne($erreur) : $erreur;
        }
    }

    /**
     * @return array<array-key, mixed>|null
     *
     * @throws EchecAppelExterne
     * @throws CoupureRne
     */
    private function lire(RneConnecteur $connecteur, string $siren): ?array
    {
        $reponse = $this->porte->envoyer(self::SERVICE, $connecteur, new LireEntreprise($siren, $this->jeton($connecteur)), [LireEntreprise::CHAMP_ATTENDU]);

        return $reponse->introuvable ? null : $reponse->corps;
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
