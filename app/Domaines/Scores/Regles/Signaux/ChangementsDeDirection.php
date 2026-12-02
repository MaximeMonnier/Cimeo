<?php

namespace App\Domaines\Scores\Regles\Signaux;

use App\Domaines\Commun\Regles\MotsDeDirection;
use App\Models\CompanyOfficer;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Nombre de jours, dans les deux ans qui précèdent `$au`, où la direction a changé : un mandat
 * commencé ou terminé, ou une modification publiée qui cite la direction. Un même jour compte une fois,
 * quel que soit le nombre de sources qui le disent.
 */
final class ChangementsDeDirection
{
    /**
     * @param  iterable<CompanyOfficer>  $mandats
     * @param  iterable<Modification>  $modifications
     */
    public static function sur24Mois(iterable $mandats, iterable $modifications, CarbonImmutable $au): int
    {
        $jours = [];

        foreach ($mandats as $mandat) {
            foreach ([$mandat->appointment_date, $mandat->removal_date] as $date) {
                if ($date !== null && self::dansLaFenetre($date, $au)) {
                    $jours[$date->toDateString()] = true;
                }
            }
        }

        foreach (Modification::recentes($modifications, $au) as $modification) {
            if (MotsDeDirection::dans($modification->texte)) {
                $jours[$modification->le->toDateString()] = true;
            }
        }

        return count($jours);
    }

    private static function dansLaFenetre(CarbonInterface $date, CarbonImmutable $au): bool
    {
        return $date->toDateString() <= $au->toDateString()
            && $date->toDateString() > $au->subMonths(Modification::FENETRE_EN_MOIS)->toDateString();
    }
}
