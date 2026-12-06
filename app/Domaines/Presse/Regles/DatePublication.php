<?php

namespace App\Domaines\Presse\Regles;

use Carbon\CarbonImmutable;

/**
 * Date d'un article : celle de sa publication, que `ma_news.date_publication` garde même longtemps
 * après la collecte, car l'article prouve une vente à cette date (R76, ADR-016). Un flux sans date,
 * ou qui en annonce une à venir, donne le jour de la collecte.
 */
final class DatePublication
{
    /** Le jour d'un article est celui de la France : un article de 0 h 30, heure de Paris, n'est pas de la veille. */
    private const FUSEAU = 'Europe/Paris';

    /** Un article publié plus d'un an avant sa collecte est compté « ancien » : il entre quand même. */
    public const JOURS_ANCIEN = 365;

    public static function choisir(?CarbonImmutable $publieLe, CarbonImmutable $collecteLe): CarbonImmutable
    {
        $jour = $collecteLe->setTimezone(self::FUSEAU)->startOfDay();
        $publie = $publieLe?->setTimezone(self::FUSEAU)->startOfDay();

        return $publie === null || $publie->greaterThan($jour) ? $jour : $publie;
    }

    public static function estAncien(CarbonImmutable $publieLe, CarbonImmutable $collecteLe): bool
    {
        return $publieLe->lessThan($collecteLe->setTimezone(self::FUSEAU)->startOfDay()->subDays(self::JOURS_ANCIEN));
    }
}
