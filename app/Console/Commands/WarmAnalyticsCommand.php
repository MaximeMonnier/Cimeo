<?php

namespace App\Console\Commands;

use App\Repository\AnalyticsRepository;
use App\Support\CacheKeys;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Réchauffage du cache de la page Analytics (/analytics) — OPT-R2, OPTIMISATION.md §17.
 *
 * Le calcul de la page (~2,3 s : bloc agrégé getGeographicData ~850 ms + getTopNafCodes +
 * 6 panels, + getTimelineData HORS cache ~780 ms à chaque requête) s'exécutait dans la requête
 * HTTP au premier chargement / à l'expiration du cache (OPTIMISATION.md §1). Cette commande le
 * recalcule hors requête (CLI/cron) et réécrit :
 *   - ANALYTICS_INDEX (bloc agrégé : stats, scoreDistribution, topSectors, geographicData, …)
 *   - ANALYTICS_TOP_OPPORTUNITIES (top 10, sans is_favorite)
 *   - les 3 vues timeline (6/12/24 mois) — préchauffées comme OPT-V2 le fait pour getSignauxMensuel
 *
 * Stratégie A (réchauffage de cache) — OPTIMISATION.md §3. TTL des caches porté à
 * CacheKeys::ANALYTICS_TTL (90 min ≥ 3× l'intervalle du cron de 30 min) pour que le cold path
 * ne réapparaisse jamais entre deux warms, même si un cycle est manqué.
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
        Cache::forget('analytics.top_naf_codes.v1'); // cache interne de getTopNafCodes
        foreach ([6, 12, 24] as $months) {
            Cache::forget(CacheKeys::ANALYTICS_TIMELINE_PREFIX . $months);
        }

        $t = microtime(true);
        $repository->getAnalyticsIndexData();        // repeuple analytics.index (+ top_naf_codes)
        $repository->getTopOpportunitiesData();      // repeuple analytics.top_opportunities_v2
        foreach ([6, 12, 24] as $months) {
            $repository->getTimelineData($months);   // repeuple analytics.timeline.v1.{months}
        }
        $this->info(sprintf('analytics:warm OK en %.1f s', microtime(true) - $t));

        return self::SUCCESS;
    }
}
