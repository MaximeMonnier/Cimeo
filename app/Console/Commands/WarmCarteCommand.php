<?php

namespace App\Console\Commands;

use App\Repository\AnalyticsRepository;
use App\Repository\VendeurRepository;
use App\Support\CacheKeys;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Réchauffage du cache de la carte d'accueil (/) — OPT-Carte.
 *
 * Les 2 couches lourdes de la carte (opportunités ~357 ms — probes PK postal_code non indexables ;
 * vendeurs ~133 ms — GROUP BY sur vendeur_potentiels) sont déjà cachées (CARTE_OPPORTUNITES /
 * CARTE_VENDEURS) mais s'exécuteraient dans la requête HTTP au premier chargement / à l'expiration.
 * Cette commande les recalcule hors requête (CLI/cron) pour que l'utilisateur ne tombe jamais sur
 * un cache vide.
 *
 * La couche annonces (getCarteAnnonces, ~9 ms) n'est pas réchauffée — son cold path est négligeable.
 *
 * Stratégie A (réchauffage de cache) — OPTIMISATION.md §3. TTL des caches porté à
 * CacheKeys::CARTE_TTL (90 min ≥ 3× l'intervalle du cron de 30 min) pour que le cold path ne
 * réapparaisse jamais entre deux warms, même si un cycle est manqué.
 */
class WarmCarteCommand extends Command
{
    protected $signature   = 'carte:warm';
    protected $description = 'Recalcule et met en cache les agrégations de la carte d\'accueil / (hors requête HTTP)';

    public function handle(AnalyticsRepository $analytics, VendeurRepository $vendeur): int
    {
        set_time_limit(0); // calcul autorisé en CLI

        Cache::forget(CacheKeys::CARTE_OPPORTUNITES);
        Cache::forget(CacheKeys::CARTE_VENDEURS);

        $t = microtime(true);
        $analytics->getCarteOpportunites();      // repeuple carte.opportunites_dept_famille.v1
        $vendeur->getVendeursByDeptFamille();    // repeuple carte.vendeurs_dept_famille.v1
        $this->info(sprintf('carte:warm OK en %.1f s', microtime(true) - $t));

        return self::SUCCESS;
    }
}
