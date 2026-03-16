<?php

namespace App\Services;

use App\Http\Integrations\Ban\BanConnector;
use App\Http\Integrations\Ban\Requests\GetGeocodeRequest;
use App\Models\Company;
use App\Models\EnrichmentLog;
use Illuminate\Support\Facades\Log;

/**
 * Service de géocodage via l'API BAN (Base Adresse Nationale)
 *
 * API gratuite, sans authentification, sans limite officielle
 * Recommandation : 100ms entre requêtes pour éviter les 429
 */
class BanGeocoderService
{
    protected BanConnector $connector;

    public function __construct()
    {
        $this->connector = new BanConnector();
    }

    /**
     * Géocode une entreprise et met à jour latitude/longitude en BDD.
     *
     * @return bool true si le géocodage a réussi
     */
    public function enrichCompany(Company $company): bool
    {
        $startTime = microtime(true);

        // Ignorer les entreprises sans adresse
        if (empty($company->address) || empty($company->postal_code)) {
            return false;
        }

        try {
            $request  = new GetGeocodeRequest($company->address, $company->postal_code);
            $response = $this->connector->send($request);

            if (!$response->successful()) {
                $this->logEnrichment($company, 'failed', "API error: {$response->status()}", $startTime);
                return false;
            }

            $data = $response->json();

            if (empty($data['features'])) {
                $this->logEnrichment($company, 'failed', "No geocoding result for {$company->siren}", $startTime);
                return false;
            }

            $coords = $data['features'][0]['geometry']['coordinates'] ?? null;

            if (!$coords || count($coords) < 2) {
                $this->logEnrichment($company, 'failed', "Invalid coordinates for {$company->siren}", $startTime);
                return false;
            }

            // GeoJSON : [longitude, latitude]
            $company->longitude = $coords[0];
            $company->latitude  = $coords[1];
            $company->save();

            $this->logEnrichment($company, 'success', null, $startTime);

            return true;

        } catch (\Exception $e) {
            Log::error("BAN geocoding failed for {$company->siren}", [
                'error' => $e->getMessage(),
            ]);

            $this->logEnrichment($company, 'failed', $e->getMessage(), $startTime);
            return false;
        }
    }

    /**
     * Géocode un batch d'entreprises avec 100ms entre chaque requête.
     *
     * @param  int  $limit  Nombre maximum d'entreprises à traiter
     * @param  bool $force  Si true, re-géocode même si lat/lng déjà présents
     * @return array{success: int, failed: int, skipped: int, total: int}
     */
    public function enrichCompanies(int $limit = 500, bool $force = false): array
    {
        $stats = ['success' => 0, 'failed' => 0, 'skipped' => 0, 'total' => 0];

        $query = Company::query()
            ->whereNotNull('address')
            ->where('address', '!=', '')
            ->whereNotNull('postal_code')
            ->where('postal_code', '!=', '');

        if (!$force) {
            $query->whereNull('latitude');
        }

        $query->limit($limit);

        $stats['total'] = $query->count();

        $query->chunk(100, function ($companies) use (&$stats) {
            foreach ($companies as $company) {
                $result = $this->enrichCompany($company);

                if ($result) {
                    $stats['success']++;
                } else {
                    $stats['failed']++;
                }

                // 100ms entre requêtes
                usleep(100000);
            }
        });

        return $stats;
    }

    protected function logEnrichment(Company $company, string $status, ?string $error, float $startTime): void
    {
        $durationMs = (int) round((microtime(true) - $startTime) * 1000);

        EnrichmentLog::create([
            'company_id'        => $company->id,
            'source_type'       => 'ban',
            'status'            => $status,
            'records_added'     => 0,
            'records_updated'   => $status === 'success' ? 1 : 0,
            'records_deleted'   => 0,
            'error_message'     => $error,
            'duration_ms'       => $durationMs,
        ]);
    }
}
