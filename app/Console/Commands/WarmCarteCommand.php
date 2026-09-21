<?php

namespace App\Console\Commands;

use App\Repository\AnalyticsRepository;
use App\Repository\VendeurRepository;
use App\Support\CacheKeys;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Réchauffage du cache de la carte d'accueil — Stratégie A (OPTIMISATION.md §3).
 * Recalcule hors requête HTTP les 2 couches lourdes : opportunités (~357 ms, probes PK
 * `postal_code` non indexables) et vendeurs (~133 ms, GROUP BY sur `vendeur_potentiels`).
 * La couche annonces (~9 ms) n'est pas réchauffée, son cold path est négligeable.
 *
 * ⚠️ TTL `CacheKeys::CARTE_TTL` = 90 min, soit ≥ 3× l'intervalle du cron — sinon le cache
 * expire entre deux passages et un utilisateur paie le calcul à froid.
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
        Cache::forget(CacheKeys::CARTE_FRESHNESS_REPRISES);
        Cache::forget(CacheKeys::CARTE_FRESHNESS_VENDEUR);

        $t = microtime(true);
        // ⚠️ Ne pas recopier ici le numéro de version des clés : `Cache::forget` ci-dessus passe déjà
        //    par `CacheKeys`, un commentaire versionné serait une seconde déclaration à tenir à jour.
        $analytics->getCarteOpportunites();
        $vendeur->getVendeursByDeptFamille();
        // Dates de fraîcheur affichées sous le filtre « Fraîcheur » (~31 ms au total, dominés par
        // le MAX(procedure_date) des reprises) — recalculées ici pour que le chargement warm de la
        // page ne touche aucune table.
        $analytics->getCarteOpportunitesMaxDate();
        $vendeur->getCarteMaxDates();
        $this->info(sprintf('carte:warm OK en %.1f s', microtime(true) - $t));

        return self::SUCCESS;
    }
}
