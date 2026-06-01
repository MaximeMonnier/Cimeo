<?php

namespace App\Console\Commands;

use App\Repository\VendeurRepository;
use Illuminate\Console\Command;

/**
 * Réchauffage du cache de la page Acquereurs (Module Vendeur) — OPT-V4, OPTIMISATION.md §19.
 *
 * Le jeu de base des acquéreurs (`VendeurRepository::getAcquereurs`) est déjà caché, mais son
 * cold path (~12 s/an : scan JSON `bodacc_raw` de ~44k annonces `cession_fonds` + `json_decode`
 * PHP par ligne — non-indexable, cf. EXPLAIN §19) s'exécutait dans la requête HTTP au premier
 * chargement / à l'expiration du cache (OPTIMISATION.md §1). Cette commande le recalcule hors
 * requête (CLI/cron) et réécrit le cache des vues par défaut (`famille=''`) pour 2024 + 2025,
 * de sorte que l'utilisateur ne tombe jamais sur un cache vide.
 *
 * Stratégie A (réchauffage de cache) — OPTIMISATION.md §3. Le cache a été migré du driver `file`
 * vers le driver par défaut `database` (blob ~9,57 Mo < MEDIUMTEXT 16 Mo et < `max_allowed_packet`
 * 64 Mo) : le store partagé scheduler↔web garantit que le cache réchauffé est immédiatement visible
 * par le web, sans le piège de permissions `root`/`www-data` du driver `file` (dette §9 Infra).
 * TTL du cache porté à 90 min (`VendeurRepository::ACQUEREURS_TTL`, ≥ 3× l'intervalle du cron de
 * 30 min) → le cold path ne réapparaît jamais entre deux warms, même si un cycle est manqué.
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
