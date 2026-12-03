<?php

namespace App\Console\Commands;

use App\Repository\VendeurRepository;
use App\Support\CacheKeys;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Réchauffe les pages du module Vendeur (tableau de bord, liste, analyse) pour la vue par défaut, hors requête HTTP
 * (ADR-016) : après la chaîne de nuit, dont les écritures de scores changent la génération que portent leurs clés.
 * Les clés sont oubliées d'abord : un cache encore valide mais près d'expirer serait gardé, et le calcul à froid
 * retomberait sur un utilisateur.
 */
class WarmVendeursCommand extends Command
{
    protected $signature = 'vendeur:warm';

    protected $description = 'Recalcule et met en cache les pages du module Vendeur (hors requête HTTP)';

    /** Les mois que la page Analyse propose pour les signaux mensuels. */
    private const MOIS_DES_SIGNAUX = [6, 12, 24];

    public function handle(VendeurRepository $vendeurs): int
    {
        set_time_limit(0);

        Cache::deleteMultiple(self::cles());

        $debut = microtime(true);
        $vendeurs->getStats();
        $vendeurs->getTopVendeurs(10);
        $vendeurs->getDistinctFamilles();
        $vendeurs->getDistinctDepartements();
        $vendeurs->getAnalyseAggregates('');
        $vendeurs->getVendeurGeographicData('');

        foreach (self::MOIS_DES_SIGNAUX as $mois) {
            $vendeurs->getSignauxMensuel($mois, '');
        }

        $this->info(sprintf('vendeur:warm OK en %.1f s', microtime(true) - $debut));

        return self::SUCCESS;
    }

    /**
     * @return list<string> les clés de la vue par défaut, à la génération des scores courante
     */
    public static function cles(): array
    {
        return [
            CacheKeys::vendeurStats(),
            CacheKeys::vendeurTop(10),
            CacheKeys::vendeurFamilles(),
            CacheKeys::vendeurDepartements(),
            CacheKeys::vendeurAnalyse(''),
            CacheKeys::vendeurCarteGeo(''),
            ...array_map(fn (int $mois): string => CacheKeys::vendeurSignauxMensuel($mois, ''), self::MOIS_DES_SIGNAUX),
        ];
    }
}
