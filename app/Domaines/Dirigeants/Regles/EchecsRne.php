<?php

namespace App\Domaines\Dirigeants\Regles;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Rne\ClientRne;
use App\Domaines\Commun\AppelsExternes\Rne\CoupureRne;

/**
 * Traduit les erreurs propres au RNE en échec d'appel externe, pour un appelant qui ne s'arrête
 * pas sur elles (porte des fiches, banc de comparaison, tâche par clé) : écrit une fois, même
 * statut et même motif partout (règle 5 de l'ADR-010).
 */
final class EchecsRne
{
    /**
     * Le RNE a répondu, mais la fiche n'a pas la forme attendue : refus propre à ce SIREN, pas une panne.
     */
    public static function ficheMalFormee(FicheMalFormee $erreur): EchecAppelExterne
    {
        return new EchecAppelExterne(ClientRne::SERVICE, 200, 'fiche mal formée', $erreur);
    }

    /**
     * La coupure du RNE comptée comme une panne du service.
     */
    public static function coupure(CoupureRne $coupure): EchecAppelExterne
    {
        return new EchecAppelExterne(ClientRne::SERVICE, null, 'coupure du RNE', $coupure);
    }
}
