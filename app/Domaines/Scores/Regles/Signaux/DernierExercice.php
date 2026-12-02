<?php

namespace App\Domaines\Scores\Regles\Signaux;

use App\Models\FinancialData;
use Carbon\CarbonImmutable;

/**
 * Le dernier exercice clos à la date `$au` : son chiffre d'affaires et son résultat.
 */
final class DernierExercice
{
    /**
     * @param  iterable<FinancialData>  $exercices
     */
    public static function avant(iterable $exercices, CarbonImmutable $au): ?FinancialData
    {
        $dernier = null;

        foreach ($exercices as $exercice) {
            if ($exercice->fiscal_year_end === null || $exercice->fiscal_year_end->toDateString() > $au->toDateString()) {
                continue;
            }

            if ($dernier === null || [$exercice->fiscal_year_end, $exercice->id] > [$dernier->fiscal_year_end, $dernier->id]) {
                $dernier = $exercice;
            }
        }

        return $dernier;
    }
}
