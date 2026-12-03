<?php

namespace App\Domaines\Scores\Regles;

use Carbon\CarbonImmutable;

/**
 * Le jour auquel le domaine `Scores` calcule : tâches, porte et comparaisons lisent leurs données à cette date.
 */
final class JourDuCalcul
{
    private const FUSEAU = 'Europe/Paris';

    /**
     * Aujourd'hui, à minuit dans le fuseau de l'application, comme les dates lues en base : le fuseau de Paris ne sert
     * qu'à savoir quel jour on est.
     */
    public static function aujourdhui(): CarbonImmutable
    {
        return CarbonImmutable::parse(CarbonImmutable::now(self::FUSEAU)->toDateString());
    }
}
