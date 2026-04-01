<?php

namespace App\Services;

use App\Http\Integrations\Infogreffe\InfogreffeConnector;
use App\Http\Integrations\Infogreffe\Requests\GetComptesAnnuelsRequest;
use App\Models\Company;
use App\Models\FinancialData;
use App\Services\Traits\HandlesNetworkErrors;
use App\Services\Traits\LogsEnrichment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Service d'enrichissement via l'API Infogreffe Open Data
 *
 * Source gratuite de comptes annuels déposés au greffe :
 * - Chiffre d'affaires, résultat net, total bilan par exercice
 *
 * Rate limit sans clé : ~100 req/h → 1s entre appels recommandé.
 * Ne remplace pas Pappers (moins de données), mais utile pour
 * augmenter le taux de valorisation sans coût.
 */
class InfogreffeService
{
    use HandlesNetworkErrors;
    use LogsEnrichment;

    protected InfogreffeConnector $connector;

    public function __construct()
    {
        $this->connector = new InfogreffeConnector();
    }

    protected function getEnrichmentSourceType(): string
    {
        return 'infogreffe';
    }

    /**
     * Enrichit une entreprise avec ses comptes annuels Infogreffe
     *
     * Ne remplace jamais les données source='pappers' sur le même exercice.
     */
    public function enrichCompany(Company $company): bool
    {
        $startTime = microtime(true);

        if (empty($company->siren) || strlen($company->siren) !== 9) {
            $this->logEnrichment($company, 'failed', 0, 0, 0, 'Invalid or missing SIREN', $startTime);
            return false;
        }

        try {
            $request  = new GetComptesAnnuelsRequest($company->siren);
            $response = $this->connector->send($request);

            if (!$response->successful()) {
                $this->logEnrichment($company, 'failed', 0, 0, 0, "API error: {$response->status()}", $startTime);
                return false;
            }

            $data    = $response->json();
            $records = $data['records'] ?? [];

            if (empty($records)) {
                $this->logEnrichment($company, 'failed', 0, 0, 0, "No comptes annuels for SIREN {$company->siren}", $startTime);
                return false;
            }

            $stats = ['added' => 0, 'updated' => 0];

            DB::beginTransaction();
            try {
                foreach ($records as $record) {
                    $fields     = $record['fields'] ?? [];
                    $fiscalYear = $fields['annee_cloture'] ?? null;

                    if ($fiscalYear === null) {
                        continue;
                    }

                    // Ne jamais écraser les données Pappers sur le même exercice
                    $pappersExists = FinancialData::where('company_id', $company->id)
                        ->where('fiscal_year', (int) $fiscalYear)
                        ->where('source', 'pappers')
                        ->exists();

                    if ($pappersExists) {
                        continue;
                    }

                    $result = FinancialData::updateOrCreate(
                        [
                            'company_id'  => $company->id,
                            'fiscal_year' => (int) $fiscalYear,
                            'source'      => 'infogreffe',
                        ],
                        [
                            'revenue'      => isset($fields['chiffre_affaires']) ? (float) $fields['chiffre_affaires'] : null,
                            'profit'       => isset($fields['resultat_net']) ? (float) $fields['resultat_net'] : null,
                            'total_assets' => isset($fields['total_bilan']) ? (float) $fields['total_bilan'] : null,
                        ]
                    );

                    if ($result->wasRecentlyCreated) {
                        $stats['added']++;
                    } else {
                        $stats['updated']++;
                    }
                }

                DB::commit();
            } catch (\Throwable $e) {
                DB::rollBack();
                throw $e;
            }

            $this->logEnrichment($company, 'success', $stats['added'], $stats['updated'], 0, null, $startTime);

            return true;

        } catch (\Throwable $e) {
            Log::error("Infogreffe enrichment failed for {$company->siren}", [
                'error' => $e->getMessage(),
            ]);

            $this->logEnrichment($company, 'failed', 0, 0, 0, $e->getMessage(), $startTime);
            return false;
        }
    }

    /**
     * Enrichit les entreprises is_target sans financial_data (ou avec seulement source='infogreffe')
     *
     * @return array{total: int, success: int, failed: int}
     */
    public function enrichCompanies(int $limit = 500): array
    {
        $stats   = ['total' => 0, 'success' => 0, 'failed' => 0];
        $counter = 0;

        $query = Company::query()
            ->where('is_target', true)
            ->whereNotNull('siren')
            ->where('siren', '!=', '')
            ->whereDoesntHave('financialData', function ($q) {
                $q->where('source', 'pappers');
            })
            ->limit($limit);

        $query->chunk(100, function ($companies) use (&$stats, &$counter) {
            DB::reconnect();

            foreach ($companies as $company) {
                $stats['total']++;
                $counter++;

                if ($this->enrichCompany($company)) {
                    $stats['success']++;
                } else {
                    $stats['failed']++;
                }

                usleep(1000000); // 1s entre requêtes (rate limit conservatif)
            }
        });

        return $stats;
    }
}
