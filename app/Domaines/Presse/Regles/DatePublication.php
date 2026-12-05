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
    /** Un article publié plus d'un an avant sa collecte est compté « ancien » : il entre quand même. */
    public const JOURS_ANCIEN = 365;

    public static function choisir(?CarbonImmutable $publieLe, CarbonImmutable $collecteLe): CarbonImmutable
    {
        $jour = $collecteLe->utc()->startOfDay();

        return $publieLe === null || $publieLe->utc()->startOfDay()->greaterThan($jour)
            ? $jour
            : $publieLe->utc()->startOfDay();
    }

    public static function estAncien(CarbonImmutable $publieLe, CarbonImmutable $collecteLe): bool
    {
        return $publieLe->lessThan($collecteLe->utc()->startOfDay()->subDays(self::JOURS_ANCIEN));
    }
}
