<?php

namespace App\Console\Commands;

use App\Repository\CessionsRepository;
use App\Support\CacheKeys;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Réchauffage du cache de la page Analyse Sectorielle — Stratégie A (OPTIMISATION.md §3), OPT-C1.
 * Recalcule hors requête HTTP les 6 panels (~97 s à froid pour year=0) : vue par défaut (year=0)
 * + chaque année.
 *
 * ⚠️ Les vues filtrées par famille/département restent calculées à la demande — limite assumée.
 */
class WarmAnalyseSectorielleCommand extends Command
{
    protected $signature   = 'cessions:warm-analyse';
    protected $description = 'Recalcule et met en cache la page Analyse Sectorielle (hors requête HTTP)';

    /** Jeux standards à préchauffer : toutes années (0) + chaque année. */
    // ⚠️ Plus de liste figée : doit suivre l'année courante, sinon l'année en cours
    //    (alimentée par le cron `bodacc:scan-year`) n'est jamais préchauffée.

    public function handle(CessionsRepository $repository): int
    {
        set_time_limit(0); // calcul long autorisé en CLI

        $start = microtime(true);

        foreach (CessionsRepository::warmYears() as $year) {
            $filters = $repository->normalizeAnalyseFilters(['year' => $year]);

            // Force le recalcul : on vide les clés avant de les repeupler.
            // ⚠️ LES DEUX. Le panneau « Top secteurs » a son propre cache, partagé par les 25
            //    familles (il ne dépend pas d'elles). N'oublier que celui-là ferait servir un
            //    « Top secteurs » périmé jusqu'à l'expiration du TTL — 26 h — pendant que le
            //    reste de la page serait frais, et le réchauffage dirait « OK » chaque nuit.
            Cache::forget($repository->analyseCacheKey($filters));
            Cache::forget(CacheKeys::cessionsSecteurs($filters));

            $t = microtime(true);
            $repository->getAnalyseData($filters);
            $this->info(sprintf('  year=%-4s réchauffé en %6.1f s', $year, microtime(true) - $t));
        }

        $this->info(sprintf('cessions:warm-analyse OK — %d jeux en %.1f s', count(CessionsRepository::warmYears()), microtime(true) - $start));

        return self::SUCCESS;
    }
}
