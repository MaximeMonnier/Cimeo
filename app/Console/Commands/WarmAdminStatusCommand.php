<?php

namespace App\Console\Commands;

use App\Services\AdminStatusService;
use App\Support\CacheKeys;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Réchauffage du cache des stats /admin — Stratégie A (OPTIMISATION.md §3), OPT-A1.
 * Recalcule hors requête HTTP les 3 agrégations lourdes d'`AdminStatusService::getStatus()`
 * (companies + bodacc_scan + UNION ALL des comptages de tables), ~9,5 s à froid.
 *
 * ⚠️ TTL des agrégats = 600 s, soit ≥ 2× l'intervalle du cron (4 min) — sinon le cache expire
 * entre deux passages et un utilisateur paie le calcul à froid.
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
