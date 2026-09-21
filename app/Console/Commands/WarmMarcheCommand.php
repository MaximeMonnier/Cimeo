<?php

namespace App\Console\Commands;

use App\Repository\CessionsRepository;
use App\Support\CacheKeys;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Réchauffage des caches Synthèse Marché + Comparaison — Stratégie A (OPTIMISATION.md §3), OPT-C2.
 * Les deux pages agrègent des centaines de milliers de lignes `bodacc_scan` : Synthèse ~26 s à
 * froid, Comparaison ~13 s. Couvre la vue par défaut (year=0) + chaque année + la paire des deux
 * années les plus récentes.
 *
 * ⚠️ Les vues filtrées interactivement (autre paire de comparaison) gardent leur cold path —
 * limite assumée, comme OPT-C1/V4.
 */
class WarmMarcheCommand extends Command
{
    protected $signature   = 'cessions:warm-marche';
    protected $description = 'Recalcule et met en cache les pages Synthèse Marché + Comparaison (hors requête HTTP)';

    public function handle(CessionsRepository $repository): int
    {
        set_time_limit(0); // calcul long autorisé en CLI

        $start = microtime(true);

        // Synthèse Marché : year=0 (défaut) + chaque année
        foreach (CessionsRepository::warmYears() as $year) {
            Cache::forget(CacheKeys::cessionsSynthese($year));
            Cache::forget(CacheKeys::cessionsSyntheseCarte($year));
            Cache::forget(CacheKeys::cessionsTopAcquereursVolume($year, 10));

            $t = microtime(true);
            $repository->getSyntheseData($year);
            $this->info(sprintf('  synthese  year=%-4s réchauffé en %6.1f s', $year, microtime(true) - $t));
        }

        // Comparaison : vue globale + paire par défaut (2 années récentes)
        Cache::forget(CacheKeys::CESSIONS_COMPARAISON_YEARS);
        Cache::forget(CacheKeys::CESSIONS_COMPARAISON_ALLYEARS);

        $availableYears = $repository->getComparaisonAvailableYears();
        $yearB = $availableYears[0] ?? (int) date('Y');
        $yearA = $availableYears[1] ?? $yearB;
        Cache::forget(CacheKeys::cessionsComparaisonPair($yearA, $yearB));

        $t = microtime(true);
        $repository->getComparaisonAllYearsData($availableYears);
        $repository->getComparaisonPairData($yearA, $yearB);
        $this->info(sprintf('  comparaison %d/%d réchauffé en %6.1f s', $yearA, $yearB, microtime(true) - $t));

        $this->info(sprintf('cessions:warm-marche OK en %.1f s', microtime(true) - $start));

        return self::SUCCESS;
    }
}
