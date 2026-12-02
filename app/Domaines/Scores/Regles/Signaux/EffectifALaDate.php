<?php

namespace App\Domaines\Scores\Regles\Signaux;

use App\Models\HistoriqueTrancheEffectif;
use App\Support\TrancheEffectif;
use Carbon\CarbonImmutable;

/**
 * Tranche d'effectif à une date, et sa baisse sur deux ans, lues dans l'historique des tranches (ADR-015).
 */
final class EffectifALaDate
{
    /**
     * @param  iterable<HistoriqueTrancheEffectif>  $historique
     */
    public static function tranche(iterable $historique, CarbonImmutable $au): ?string
    {
        foreach ($historique as $ligne) {
            if ($ligne->debut_le->lessThanOrEqualTo($au->endOfDay()) && ($ligne->fin_le === null || $ligne->fin_le->greaterThan($au->endOfDay()))) {
                return $ligne->tranche_effectif;
            }
        }

        return null;
    }

    /**
     * @param  iterable<HistoriqueTrancheEffectif>  $historique
     */
    public static function baisse(iterable $historique, CarbonImmutable $au): bool
    {
        $aujourdhui = self::tranche($historique, $au);
        $avant = self::tranche($historique, $au->subMonths(Modification::FENETRE_EN_MOIS));

        return $aujourdhui !== null && $avant !== null
            && TrancheEffectif::approxHeadcount($aujourdhui) < TrancheEffectif::approxHeadcount($avant);
    }
}
