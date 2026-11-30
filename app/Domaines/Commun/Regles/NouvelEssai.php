<?php

namespace App\Domaines\Commun\Regles;

use Carbon\CarbonInterface;

/**
 * Délai avant de réessayer un SIREN qu'un service n'a pas rendu : le RNE l'ignore
 * (`rne_introuvable_le`) ou la Recherche d'entreprises ne le rend pas (`annuaire_essai_le`).
 * Écrit une fois, lu par les dirigeants et par le téléchargement des bilans (ADR-015, R40).
 */
final class NouvelEssai
{
    public const JOURS = 30;

    /**
     * Un essai daté à partir de cette date est encore trop récent pour être refait.
     */
    public static function depuis(CarbonInterface $maintenant): CarbonInterface
    {
        return $maintenant->copy()->subDays(self::JOURS);
    }
}
