<?php

namespace App\Domaines\Scores\Regles\Signaux;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Mois de retard du dépôt des comptes à la date `$au` : mois écoulés depuis la clôture du dernier
 * exercice connu, au-delà du délai de dépôt d'un an.
 */
final class RetardDeDepot
{
    private const DELAI_EN_MOIS = 12;

    /**
     * @param  iterable<CarbonInterface>  $clotures  clôtures des exercices connus (comptes lus, dépôts publiés)
     * @return int|null null : aucun exercice clos au plus tard `$au`
     */
    public static function mois(iterable $clotures, CarbonImmutable $au): ?int
    {
        $derniere = null;

        foreach ($clotures as $cloture) {
            if ($cloture->toDateString() <= $au->toDateString() && ($derniere === null || $cloture->greaterThan($derniere))) {
                $derniere = $cloture;
            }
        }

        if ($derniere === null) {
            return null;
        }

        $ecoules = ($au->year - $derniere->year) * 12 + $au->month - $derniere->month - ($au->day < $derniere->day ? 1 : 0);

        return max(0, $ecoules - self::DELAI_EN_MOIS);
    }
}
