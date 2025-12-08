<?php

namespace App\Services;

use App\Http\Integrations\AnnuaireEntreprises\AnnuaireEntreprisesConnector;
use App\Http\Integrations\AnnuaireEntreprises\Requests\GetCompanyRequest;
use App\Models\Company;
use App\Models\EnrichmentLog;
use Illuminate\Support\Facades\Log;

/**
 * Service d'enrichissement via l'API Annuaire Entreprises (data.gouv.fr)
 *
 * Source gratuite et illimitée (200 req/min)
 * Fournit: effectifs précis, adresse complète, dates clés, NAF détaillé
 */
class AnnuaireEntreprisesService
{
    protected AnnuaireEntreprisesConnector $connector;

    public function __construct()
    {
        $this->connector = new AnnuaireEntreprisesConnector();
    }

    /**
     * Enrichit une entreprise avec les données de l'Annuaire
     */
    public function enrichCompany(Company $company, int $maxRetries = 3): bool
    {
        $startTime = microtime(true);
        $lastError = null;

        // Validation du SIREN
        if (empty($company->siren) || strlen($company->siren) !== 9) {
            $this->logEnrichment($company, 'failed', 0, 0, 0, 'Invalid or missing SIREN', $startTime);
            return false;
        }

        // Retry logic for network failures
        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            try {
                // Requête API
                $request = new GetCompanyRequest($company->siren);
                $response = $this->connector->send($request);

                if (!$response->successful()) {
                    $errorMsg = "API error: {$response->status()}";

                    // Retry on 5xx server errors or 429 rate limit
                    if ($response->status() >= 500 || $response->status() === 429) {
                        if ($attempt < $maxRetries) {
                            $delay = $attempt * 500000; // 500ms, 1s, 1.5s
                            usleep($delay);
                            continue;
                        }
                    }

                    $this->logEnrichment($company, 'failed', 0, 0, 0, $errorMsg, $startTime);
                    return false;
                }

                $data = $response->json();

                // Vérifier qu'on a des résultats
                if (empty($data['results']) || count($data['results']) === 0) {
                    $this->logEnrichment($company, 'failed', 0, 0, 0, "No results found for SIREN {$company->siren}", $startTime);
                    return false;
                }

                $entreprise = $data['results'][0];

                // Extraction et mise à jour des données
                $updated = $this->updateCompanyData($company, $entreprise);

                // Log du succès
                $this->logEnrichment(
                    $company,
                    'success',
                    $updated > 0 ? 0 : 0,
                    $updated,
                    0,
                    null,
                    $startTime
                );

                return true;
            } catch (\Exception $e) {
                $lastError = $e->getMessage();

                // Retry on network/DNS errors
                if ($this->isNetworkError($e) && $attempt < $maxRetries) {
                    Log::warning("Annuaire API network error for {$company->siren}, retrying ({$attempt}/{$maxRetries})", [
                        'error' => $e->getMessage(),
                    ]);

                    $delay = $attempt * 500000; // 500ms, 1s, 1.5s
                    usleep($delay);
                    continue;
                }

                // Final failure
                Log::error("Annuaire Entreprises enrichment failed for {$company->siren}", [
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                    'attempts' => $attempt,
                ]);

                $this->logEnrichment($company, 'failed', 0, 0, 0, $lastError, $startTime);
                return false;
            }
        }

        // Should not reach here, but just in case
        $this->logEnrichment($company, 'failed', 0, 0, 0, $lastError ?? 'Max retries exceeded', $startTime);
        return false;
    }

    /**
     * Vérifie si l'erreur est liée au réseau (DNS, connexion, timeout)
     */
    protected function isNetworkError(\Exception $e): bool
    {
        $message = strtolower($e->getMessage());

        return str_contains($message, 'could not resolve host') ||
               str_contains($message, 'connection refused') ||
               str_contains($message, 'connection timed out') ||
               str_contains($message, 'network is unreachable') ||
               str_contains($message, 'curl error 6') ||
               str_contains($message, 'curl error 7') ||
               str_contains($message, 'curl error 28');
    }

    /**
     * Met à jour les données de l'entreprise
     */
    protected function updateCompanyData(Company $company, array $data): int
    {
        $updates = 0;

        // Adresse complète du siège
        if (isset($data['siege']['adresse'])) {
            $company->address = $data['siege']['adresse'];
            $updates++;
        }

        if (isset($data['siege']['code_postal'])) {
            $company->postal_code = $data['siege']['code_postal'];
            $updates++;
        }

        if (isset($data['siege']['libelle_commune'])) {
            $company->city = $data['siege']['libelle_commune'];
            $updates++;
        }

        // Code NAF/APE
        if (isset($data['activite_principale'])) {
            $company->naf_code = $data['activite_principale'];
            $company->activity = $data['activite_principale']; // Aussi pour compatibilité
            $updates++;
        }

        // Raison sociale (peut être null pour les auto-entrepreneurs)
        if (isset($data['nom_raison_sociale']) && $data['nom_raison_sociale'] !== null) {
            $company->name = $data['nom_raison_sociale'];
            $updates++;
        } elseif (isset($data['nom_complet'])) {
            $company->name = $data['nom_complet'];
            $updates++;
        }

        // Date de création
        if (isset($data['date_creation'])) {
            $company->creation_date = $data['date_creation'];
            $updates++;
        }

        // Nature juridique (code INSEE)
        if (isset($data['nature_juridique'])) {
            $company->legal_form = $data['nature_juridique'];
            $updates++;
        }

        // État administratif (A=actif, C=cessé)
        if (isset($data['etat_administratif'])) {
            $company->status = $data['etat_administratif'] === 'A' ? 'active' : 'closed';
            $updates++;
        }

        // Effectifs (tranche d'effectifs INSEE)
        // NN = non employeur, 00 = 0 salarié, 01 = 1-2 salariés, etc.
        if (isset($data['tranche_effectif_salarie'])) {
            $tranche = $data['tranche_effectif_salarie'];
            $company->effectifs = $this->mapEffectifTranche($tranche);
            $company->employees_count = $company->effectifs;
            $updates++;
        }

        // Caractère employeur
        if (isset($data['caractere_employeur'])) {
            if ($data['caractere_employeur'] === 'N' && !isset($data['tranche_effectif_salarie'])) {
                $company->effectifs = 0;
                $company->employees_count = 0;
                $updates++;
            }
        }

        // Sauvegarde si des changements
        if ($updates > 0) {
            $company->save();
        }

        return $updates;
    }

    /**
     * Convertit la tranche d'effectifs INSEE en nombre approximatif
     */
    protected function mapEffectifTranche(string $tranche): int
    {
        return match ($tranche) {
            'NN' => 0,  // Non employeur
            '00' => 0,  // 0 salarié
            '01' => 1,  // 1 ou 2 salariés
            '02' => 5,  // 3 à 5 salariés
            '03' => 7,  // 6 à 9 salariés
            '11' => 12, // 10 à 19 salariés
            '12' => 35, // 20 à 49 salariés
            '21' => 75, // 50 à 99 salariés
            '22' => 150, // 100 à 199 salariés
            '31' => 300, // 200 à 249 salariés
            '32' => 375, // 250 à 499 salariés
            '41' => 750, // 500 à 999 salariés
            '42' => 1500, // 1 000 à 1 999 salariés
            '51' => 3500, // 2 000 à 4 999 salariés
            '52' => 7500, // 5 000 à 9 999 salariés
            '53' => 10000, // 10 000 salariés et plus
            default => 0,
        };
    }

    /**
     * Enregistre le log d'enrichissement
     */
    protected function logEnrichment(
        Company $company,
        string $status,
        int $added,
        int $updated,
        int $deleted,
        ?string $errorMessage,
        float $startTime
    ): void {
        EnrichmentLog::create([
            'company_id' => $company->id,
            'source_type' => 'annuaire',
            'status' => $status,
            'records_added' => $added,
            'records_updated' => $updated,
            'records_deleted' => $deleted,
            'error_message' => $errorMessage,
            'duration_ms' => (int) ((microtime(true) - $startTime) * 1000),
        ]);
    }

    /**
     * Enrichit plusieurs entreprises (batch)
     */
    public function enrichCompanies(iterable $companies): array
    {
        $stats = [
            'total' => 0,
            'success' => 0,
            'failed' => 0,
        ];

        foreach ($companies as $company) {
            $stats['total']++;

            if ($this->enrichCompany($company)) {
                $stats['success']++;
            } else {
                $stats['failed']++;
            }

            // Respect du rate limit (200 req/min = 300ms entre requêtes)
            usleep(300000); // 300ms
        }

        return $stats;
    }
}
