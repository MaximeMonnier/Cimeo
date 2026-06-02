<?php

namespace App\Console\Commands;

use App\Repository\CessionsRepository;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Réchauffage des caches des pages Synthèse Marché + Comparaison (Module Cessions).
 *
 * Les deux pages agrègent à la volée des centaines de milliers de lignes `bodacc_scan`
 * (cession_fonds) : Synthèse ~26 s à froid (computeStats + getCarte non caché ~12 s),
 * Comparaison ~13 s à froid (computeSecteurs + computeAllYearsMensuel, tout non caché).
 * Ce calcul ne doit jamais s'exécuter dans une requête HTTP (OPTIMISATION.md §1).
 *
 * Stratégie A (réchauffage de cache) — OPTIMISATION.md §3 / §20 (OPT-C2).
 * Couvre la vue par défaut Synthèse (year=0) + chaque année + la vue Comparaison par
 * défaut (mode global + paire des deux années les plus récentes). Les vues filtrées
 * interactivement (Synthèse autre année déjà couverte ; Comparaison autre paire) gardent
 * leur cold path résiduel (limite assumée, cf. OPT-C1/V4).
 */
class WarmMarcheCommand extends Command
{
    protected $signature   = 'cessions:warm-marche';
    protected $description = 'Recalcule et met en cache les pages Synthèse Marché + Comparaison (hors requête HTTP)';

    public function handle(CessionsRepository $repository): int
    {
        set_time_limit(0); // calcul long autorisé en CLI

        $start = microtime(true);

        // ── Synthèse Marché : year=0 (défaut) + chaque année ──────────────────
        foreach (CessionsRepository::MARCHE_WARM_YEARS as $year) {
            Cache::forget("module_cessions_synthese_{$year}");
            Cache::forget("module_cessions_synthese_carte.v1.{$year}");
            Cache::forget("top_acquereurs_volume_{$year}_10");

            $t = microtime(true);
            $repository->getSyntheseData($year);
            $this->info(sprintf('  synthese  year=%-4s réchauffé en %6.1f s', $year, microtime(true) - $t));
        }

        // ── Comparaison : vue globale + paire par défaut (2 années récentes) ──
        Cache::forget('module_cessions_comparaison_years.v1');
        Cache::forget('module_cessions_comparaison_allyears.v1');

        $availableYears = $repository->getComparaisonAvailableYears();
        $yearB = $availableYears[0] ?? (int) date('Y');
        $yearA = $availableYears[1] ?? $yearB;
        Cache::forget("module_cessions_comparaison_pair.v1.{$yearA}_{$yearB}");

        $t = microtime(true);
        $repository->getComparaisonAllYearsData($availableYears);
        $repository->getComparaisonPairData($yearA, $yearB);
        $this->info(sprintf('  comparaison %d/%d réchauffé en %6.1f s', $yearA, $yearB, microtime(true) - $t));

        $this->info(sprintf('cessions:warm-marche OK en %.1f s', microtime(true) - $start));

        return self::SUCCESS;
    }
}
