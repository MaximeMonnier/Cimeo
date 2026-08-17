<?php

namespace App\Console\Commands;

use App\Repository\AnalyticsRepository;
use App\Support\CacheKeys;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Réchauffage du cache de la page Analytics — Stratégie A (OPTIMISATION.md §3), OPT-R2.
 * Recalcule hors requête HTTP (~2,3 s à froid) : `ANALYTICS_INDEX` (bloc agrégé, dominé par
 * `getGeographicData` ~850 ms), `ANALYTICS_TOP_OPPORTUNITIES`, et les 3 vues timeline
 * (6/12/24 mois) — cachées PAR VALEUR de `months`, comme `getSignauxMensuel` en OPT-V2.
 *
 * ⚠️ TTL `CacheKeys::ANALYTICS_TTL` = 90 min, soit ≥ 3× l'intervalle du cron — sinon le cache
 * expire entre deux passages et un utilisateur paie le calcul à froid.
 */
class WarmAnalyticsCommand extends Command
{
    protected $signature   = 'analytics:warm';
    protected $description = 'Recalcule et met en cache les stats de la page Analytics (hors requête HTTP)';

    public function handle(AnalyticsRepository $repository): int
    {
        set_time_limit(0); // calcul long autorisé en CLI

        // Force le recalcul de tous les blocs cachés de la page
        Cache::forget(CacheKeys::ANALYTICS_INDEX);
        Cache::forget(CacheKeys::ANALYTICS_TOP_OPPORTUNITIES);
        Cache::forget(CacheKeys::ANALYTICS_TOP_NAF_CODES); // cache interne de getTopNafCodes
        foreach ([6, 12, 24] as $months) {
            Cache::forget(CacheKeys::analyticsTimeline($months));
        }

        $t = microtime(true);
        $repository->getAnalyticsIndexData();        // repeuple analytics.index (+ top_naf_codes)
        $repository->getTopOpportunitiesData();      // repeuple analytics.top_opportunities_v2
        foreach ([6, 12, 24] as $months) {
            $repository->getTimelineData($months);   // repeuple CacheKeys::analyticsTimeline($months)
        }
        $this->info(sprintf('analytics:warm OK en %.1f s', microtime(true) - $t));

        return self::SUCCESS;
    }
}
