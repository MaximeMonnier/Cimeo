<?php

namespace App\Console\Commands;

use App\Repository\CompanyRepository;
use App\Support\CacheKeys;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Réchauffage du cache du Dashboard (/) — OPT-R1, OPTIMISATION.md §16.
 *
 * Le calcul du Dashboard (~1 s : agrégation `companies` 230k lignes + 2 LEFT JOIN
 * DISTINCT + stats de score) est déjà caché (CompanyRepository::getDashboardStats /
 * getDashboardTopOpportunities) mais s'exécutait dans la requête HTTP au premier
 * chargement / à l'expiration du cache (OPTIMISATION.md §1). Cette commande le
 * recalcule hors requête (CLI/cron) et réécrit les caches `dashboard.stats` +
 * `dashboard.top_opportunities_v2`, de sorte que l'utilisateur ne tombe jamais sur
 * un cache vide.
 *
 * Stratégie A (réchauffage de cache) — OPTIMISATION.md §3. TTL des caches porté à
 * CacheKeys::DASHBOARD_TTL (90 min ≥ 3× l'intervalle du cron de 30 min) pour que le
 * cold path ne réapparaisse jamais entre deux warms, même si un cycle est manqué.
 */
class WarmDashboardCommand extends Command
{
    protected $signature   = 'dashboard:warm';
    protected $description = 'Recalcule et met en cache les stats du Dashboard / (hors requête HTTP)';

    public function handle(CompanyRepository $repository): int
    {
        set_time_limit(0); // calcul long autorisé en CLI

        // Force le recalcul des deux blocs cachés
        Cache::forget(CacheKeys::DASHBOARD_STATS);
        Cache::forget(CacheKeys::DASHBOARD_TOP_OPPORTUNITIES);

        $t = microtime(true);
        $repository->getDashboardStats();            // repeuple dashboard.stats
        $repository->getDashboardTopOpportunities(); // repeuple dashboard.top_opportunities_v2
        $this->info(sprintf('dashboard:warm OK en %.1f s', microtime(true) - $t));

        return self::SUCCESS;
    }
}
