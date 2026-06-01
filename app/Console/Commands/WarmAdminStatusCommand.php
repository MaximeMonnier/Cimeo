<?php

namespace App\Console\Commands;

use App\Services\AdminStatusService;
use App\Support\CacheKeys;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Réchauffage du cache des stats /admin (OPT-A1, OPTIMISATION.md §4).
 *
 * Les 3 agrégations lourdes de `AdminStatusService::getStatus()` (companies +
 * bodacc_scan + UNION ALL table counts) coûtent ~9,5 s à froid. Elles ne doivent
 * jamais s'exécuter pendant une requête HTTP (OPTIMISATION.md §1) : cette commande
 * les recalcule hors requête (CLI/cron) et réécrit le cache `admin.status.aggregates`,
 * de sorte que l'utilisateur ne tombe jamais sur un cache vide.
 *
 * Stratégie A (réchauffage de cache) — OPTIMISATION.md §3. TTL des agrégats porté à
 * 600 s (≥ 2× l'intervalle du cron de 4 min) pour que le cold path ne réapparaisse
 * jamais entre deux warms.
 */
class WarmAdminStatusCommand extends Command
{
    protected $signature   = 'admin:warm-status';
    protected $description = 'Recalcule et met en cache les stats /admin (hors requête HTTP)';

    public function handle(AdminStatusService $service): int
    {
        set_time_limit(0); // calcul long autorisé en CLI

        Cache::forget(CacheKeys::ADMIN_STATUS_AGGREGATES); // force le recalcul des agrégats

        $t = microtime(true);
        $service->getStatus(); // repeuple le cache via Cache::remember interne
        $this->info(sprintf('admin:warm-status OK en %.1f s', microtime(true) - $t));

        return self::SUCCESS;
    }
}
