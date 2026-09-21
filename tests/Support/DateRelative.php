<?php

namespace Tests\Support;

/**
 * Entrées datées construites RELATIVEMENT à aujourd'hui.
 *
 * ⚠️ `AgeDirigeantCriterion` calcule avec `date('Y')` et `AncienneteCriterion` avec
 * `new \DateTime()` — deux appels natifs que `Carbon::setTestNow()` n'intercepte PAS. Une date
 * écrite en dur ferait donc dériver le résultat d'un an chaque 1er janvier, et le golden
 * échouerait tout seul.
 */
final class DateRelative
{
    /** Date de naissance produisant EXACTEMENT cet âge, quel que soit le jour du test. */
    public static function naissancePourAge(int $age): string
    {
        return sprintf('%04d-%02d', (int) date('Y') - $age, (int) date('m'));
    }

    /** Date de création produisant exactement cette ancienneté — le mois de marge évite le 29 février. */
    public static function creationIlYA(int $ans): string
    {
        return date('Y-m-d', strtotime("-{$ans} years -1 month"));
    }
}
