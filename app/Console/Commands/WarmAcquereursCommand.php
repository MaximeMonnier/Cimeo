<?php

namespace App\Console\Commands;

use App\Repository\VendeurRepository;
use Illuminate\Console\Command;

/**
 * Réchauffage du cache de la page Acquereurs — Stratégie A (OPTIMISATION.md §3), OPT-V4.
 * Recalcule hors requête HTTP les vues par défaut (`famille=''`, 2024 + 2025) : le cold path
 * (~12 s/an, scan JSON `bodacc_raw` de ~44k annonces + `json_decode` PHP, non indexable) ne
 * s'exécute donc jamais dans une requête utilisateur.
 *
 * ⚠️ Cache sur le driver `database` et non `file` : le store partagé scheduler↔web rend le
 * réchauffage immédiatement visible par le web, sans le piège de permissions `root`/`www-data`.
 * ⚠️ TTL `VendeurRepository::ACQUEREURS_TTL` = 90 min, soit ≥ 3× l'intervalle du cron.
 */
class WarmAcquereursCommand extends Command
{
    protected $signature   = 'vendeur:warm-acquereurs';
    protected $description = 'Recalcule et met en cache le jeu de base des acquéreurs (page Acquereurs — hors requête HTTP)';

    public function handle(VendeurRepository $repository): int
    {
        set_time_limit(0); // calcul long autorisé en CLI (~12 s/an)

        $t = microtime(true);
        $results = $repository->warmAcquereurs(); // Cache::forget + recalcul des vues par défaut
        foreach ($results as $year => $r) {
            $this->info(sprintf('  acquereurs %d : %d lignes en %.1f s', $year, $r['total'], $r['ms'] / 1000));
        }
        $this->info(sprintf('vendeur:warm-acquereurs OK en %.1f s', microtime(true) - $t));

        return self::SUCCESS;
    }
}
