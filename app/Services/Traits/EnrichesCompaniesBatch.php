<?php

namespace App\Services\Traits;

use App\Models\Company;
use Illuminate\Support\Facades\DB;

/**
 * Fournit une méthode enrichCompanies() standard pour les batchs d'enrichissement.
 *
 * Fonctionnalités incluses :
 * - Comptage des succès / échecs
 * - Rate limiting via getRateDelayMs()
 * - Reconnexion MySQL toutes les 100 entreprises (évite les timeouts sur longs batchs)
 *
 * La classe utilisatrice doit implémenter :
 * - enrichCompany(Company $company): bool
 * - getRateDelayMs(): int  (retourner 0 si pas de rate limit)
 */
trait EnrichesCompaniesBatch
{
    abstract public function enrichCompany(Company $company): bool;

    abstract protected function getRateDelayMs(): int;

    /**
     * Enrichit un ensemble d'entreprises en batch.
     *
     * @param  iterable<Company>  $companies
     * @return array{total: int, success: int, failed: int}
     */
    public function enrichCompanies(iterable $companies): array
    {
        $stats   = ['total' => 0, 'success' => 0, 'failed' => 0];
        $counter = 0;

        foreach ($companies as $company) {
            // Reconnexion BDD toutes les 100 entrées pour éviter les timeouts MySQL
            // sur les batchs longs (>30 min avec wait_timeout MySQL à 28800s)
            if ($counter > 0 && $counter % 100 === 0) {
                DB::reconnect();
            }

            $stats['total']++;
            $counter++;

            if ($this->enrichCompany($company)) {
                $stats['success']++;
            } else {
                $stats['failed']++;
            }

            // Rate limiting inter-requêtes
            if ($this->getRateDelayMs() > 0) {
                usleep($this->getRateDelayMs() * 1000);
            }
        }

        return $stats;
    }
}
