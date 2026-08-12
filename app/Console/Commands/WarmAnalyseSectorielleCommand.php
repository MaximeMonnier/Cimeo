<?php

namespace App\Console\Commands;

use App\Repository\CessionsRepository;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Réchauffage du cache de la page Analyse Sectorielle (Module Cessions).
 *
 * Le calcul des 6 panels (~97 s à froid pour year=0) ne doit jamais s'exécuter
 * pendant une requête HTTP (OPTIMISATION.md §1). Cette commande recalcule les
 * jeux de filtres standards hors requête (CLI/cron) et réécrit le cache page,
 * de sorte que l'utilisateur ne tombe jamais sur un cache vide.
 *
 * Stratégie A (réchauffage de cache) — OPTIMISATION.md §3 / §14 (OPT-C1).
 * Couvre la vue par défaut (year=0) + chaque année. Les vues filtrées par
 * famille/département restent calculées à la demande (cold path résiduel).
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

            // Force le recalcul : on vide la clé page avant de la repeupler.
            Cache::forget($repository->analyseCacheKey($filters));

            $t = microtime(true);
            $repository->getAnalyseData($filters);
            $this->info(sprintf('  year=%-4s réchauffé en %6.1f s', $year, microtime(true) - $t));
        }

        $this->info(sprintf('cessions:warm-analyse OK — %d jeux en %.1f s', count(CessionsRepository::warmYears()), microtime(true) - $start));

        return self::SUCCESS;
    }
}
