<?php

namespace App\Services;

use App\Http\Integrations\Pappers\PappersConnector;
use App\Http\Integrations\Pappers\Requests\GetCompanyRequest;
use App\Models\Company;
use App\Models\CompanyOfficer;
use App\Models\FinancialData;
use App\Models\EnrichmentLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Service d'enrichissement via l'API Pappers
 *
 * Source premium avec données complètes:
 * - Bilans financiers (3 derniers exercices)
 * - Dirigeants et bénéficiaires effectifs
 * - Établissements
 * - Procédures collectives détaillées
 * - Liens capitalistiques
 */
class PappersService
{
    protected PappersConnector $connector;

    public function __construct()
    {
        $this->connector = new PappersConnector();
    }

    /**
     * Enrichit une entreprise avec les données Pappers
     */
    public function enrichCompany(Company $company, int $maxRetries = 3): bool
    {
        $startTime = microtime(true);
        $stats = [
            'added' => 0,
            'updated' => 0,
        ];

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
                            $delay = $attempt * 1000000; // 1s, 2s, 3s
                            usleep($delay);
                            continue;
                        }
                    }

                    $this->logEnrichment($company, 'failed', 0, 0, 0, $errorMsg, $startTime);
                    return false;
                }

                $data = $response->json();

                // Vérifier qu'on a des données
                if (empty($data) || !isset($data['siren'])) {
                    $this->logEnrichment($company, 'failed', 0, 0, 0, "No data found for SIREN {$company->siren}", $startTime);
                    return false;
                }

                // Transaction pour garantir la cohérence
                DB::beginTransaction();
                try {
                    // Mise à jour des données de base
                    $stats['updated'] += $this->updateCompanyData($company, $data);

                    // Extraction des dirigeants
                    if (isset($data['representants']) && is_array($data['representants'])) {
                        $stats['added'] += $this->extractOfficers($company, $data['representants']);
                    }

                    // Extraction des données financières
                    if (isset($data['finances']) && is_array($data['finances'])) {
                        $stats['added'] += $this->extractFinancialData($company, $data['finances']);
                    }

                    DB::commit();

                    // Log du succès
                    $this->logEnrichment(
                        $company,
                        'success',
                        $stats['added'],
                        $stats['updated'],
                        0,
                        null,
                        $startTime
                    );

                    return true;
                } catch (\Exception $e) {
                    DB::rollBack();
                    throw $e;
                }
            } catch (\Exception $e) {
                $lastError = $e->getMessage();

                // Retry on network errors
                if ($this->isNetworkError($e) && $attempt < $maxRetries) {
                    Log::warning("Pappers API network error for {$company->siren}, retrying ({$attempt}/{$maxRetries})", [
                        'error' => $e->getMessage(),
                    ]);

                    $delay = $attempt * 1000000; // 1s, 2s, 3s
                    usleep($delay);
                    continue;
                }

                // Final failure
                Log::error("Pappers enrichment failed for {$company->siren}", [
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                    'attempts' => $attempt,
                ]);

                $this->logEnrichment($company, 'failed', 0, 0, 0, $lastError, $startTime);
                return false;
            }
        }

        return false;
    }

    /**
     * Vérifie si l'erreur est liée au réseau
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
     * Met à jour les données de base de l'entreprise
     */
    protected function updateCompanyData(Company $company, array $data): int
    {
        $updates = 0;

        // Nom / Raison sociale
        if (isset($data['nom_entreprise']) && !empty($data['nom_entreprise'])) {
            $company->name = $data['nom_entreprise'];
            $updates++;
        }

        // Adresse du siège
        if (isset($data['siege']['adresse_ligne_1'])) {
            $company->address = $data['siege']['adresse_ligne_1'];
            $updates++;
        }

        if (isset($data['siege']['code_postal'])) {
            $company->postal_code = $data['siege']['code_postal'];
            $updates++;
        }

        if (isset($data['siege']['ville'])) {
            $company->city = $data['siege']['ville'];
            $updates++;
        }

        // Code NAF/APE
        if (isset($data['code_naf'])) {
            $company->naf_code = $data['code_naf'];
            $updates++;
        }

        if (isset($data['libelle_code_naf'])) {
            $company->ape_label = $data['libelle_code_naf'];
            $updates++;
        }

        // Forme juridique
        if (isset($data['forme_juridique'])) {
            $company->legal_form = $data['forme_juridique'];
            $updates++;
        }

        // Capital social
        if (isset($data['capital'])) {
            $company->capital = $data['capital'];
            $updates++;
        }

        // Date de création
        if (isset($data['date_creation'])) {
            $company->creation_date = $data['date_creation'];
            $updates++;
        }

        // Statut
        if (isset($data['statut_rcs'])) {
            $company->status = strtolower($data['statut_rcs']) === 'inscrit' ? 'active' : 'closed';
            $updates++;
        }

        // Effectifs - utiliser la moyenne des min/max ou le min si disponible
        if (isset($data['effectif_min']) && isset($data['effectif_max'])) {
            $effectif = round(($data['effectif_min'] + $data['effectif_max']) / 2);
            $company->effectifs = $effectif;
            $company->employees_count = $effectif;
            $updates++;
        } elseif (isset($data['effectif_min'])) {
            $company->effectifs = $data['effectif_min'];
            $company->employees_count = $data['effectif_min'];
            $updates++;
        }

        // Procédure collective
        if (isset($data['procedure_collective']) && $data['procedure_collective'] === true) {
            $company->health_status = 'in_difficulty';

            if (isset($data['dernier_traitement']['date_effet'])) {
                $company->procedure_date = $data['dernier_traitement']['date_effet'];
            }

            if (isset($data['dernier_traitement']['type'])) {
                $company->procedure_type = $data['dernier_traitement']['type'];
            }

            $updates++;
        }

        // Sauvegarde si des changements
        if ($updates > 0) {
            $company->save();
        }

        return $updates;
    }

    /**
     * Extrait et sauvegarde les dirigeants
     */
    protected function extractOfficers(Company $company, array $representants): int
    {
        $added = 0;

        // Supprimer les anciens dirigeants de source Pappers
        CompanyOfficer::where('company_id', $company->id)
            ->where('source', 'pappers')
            ->delete();

        foreach ($representants as $rep) {
            // Ignorer si pas de nom
            if (empty($rep['nom_complet']) && empty($rep['nom']) && empty($rep['prenom'])) {
                continue;
            }

            // Déterminer le type (personne physique ou morale)
            $type = 'pp'; // Par défaut personne physique
            if (isset($rep['personne_morale']) && $rep['personne_morale'] === true) {
                $type = 'pm';
            }

            // Déterminer le type de rôle
            $roleType = $this->determineRoleType($rep['qualite'] ?? 'Dirigeant');

            $officerData = [
                'company_id' => $company->id,
                'name' => $rep['nom_complet'] ?? ($rep['prenom'] . ' ' . $rep['nom']),
                'role' => $rep['qualite'] ?? 'Dirigeant',
                'role_type' => $roleType,
                'type' => $type,
                'appointment_date' => $rep['date_prise_de_poste'] ?? null,
                'removal_date' => $rep['date_fin_de_poste'] ?? null,
                'nationality' => $rep['nationalite'] ?? null,
                'birth_date' => $rep['date_de_naissance'] ?? null,
                'is_active' => empty($rep['date_fin_de_poste']),
                'source' => 'pappers',
            ];

            // Ajouter l'adresse si disponible
            if (isset($rep['adresse_ligne_1'])) {
                $officerData['address'] = $rep['adresse_ligne_1'];
            }

            CompanyOfficer::create($officerData);
            $added++;
        }

        return $added;
    }

    /**
     * Détermine le type de rôle basé sur la qualité
     */
    protected function determineRoleType(string $qualite): string
    {
        $qualiteLower = strtolower($qualite);

        // Liquidateurs, syndics, mandataires judiciaires
        if (str_contains($qualiteLower, 'liquidat') ||
            str_contains($qualiteLower, 'syndic') ||
            str_contains($qualiteLower, 'mandataire')) {
            return 'officer';
        }

        // Juges
        if (str_contains($qualiteLower, 'juge')) {
            return 'legal';
        }

        // Administrateurs, conseil d'administration
        if (str_contains($qualiteLower, 'administrateur') ||
            str_contains($qualiteLower, 'conseil')) {
            return 'board';
        }

        // Par défaut: executive (PDG, DG, Directeur, Gérant, etc.)
        return 'executive';
    }

    /**
     * Extrait et sauvegarde les données financières
     */
    protected function extractFinancialData(Company $company, array $finances): int
    {
        $added = 0;

        // Supprimer les anciennes données financières de source Pappers
        FinancialData::where('company_id', $company->id)
            ->where('source', 'pappers')
            ->delete();

        foreach ($finances as $finance) {
            // Ignorer si pas d'année ou de date de clôture
            if (empty($finance['annee']) && empty($finance['date_cloture_exercice'])) {
                continue;
            }

            $financialData = [
                'company_id' => $company->id,
                'fiscal_year' => $finance['annee'] ?? null,
                'fiscal_year_end' => $finance['date_cloture_exercice'] ?? null,
                'revenue' => $finance['chiffre_affaires'] ?? null,
                'gross_profit' => $finance['resultat_exploitation'] ?? null,
                'gross_result' => $finance['resultat_courant_avant_impots'] ?? null,
                'profit' => $finance['resultat'] ?? null,
                'ebitda' => $finance['excedent_brut_exploitation'] ?? null,
                'total_assets' => $finance['total_actif'] ?? null,
                'total_liabilities' => $finance['total_passif'] ?? null,
                'equity' => $finance['capitaux_propres'] ?? null,
                'employees' => $finance['effectif'] ?? null,
                'source' => 'pappers',
            ];

            // Calculer les ratios si possible
            if (!empty($finance['total_actif']) && !empty($finance['total_passif'])) {
                $financialData['debt_ratio'] = round(($finance['total_passif'] / $finance['total_actif']) * 100, 2);
            }

            if (!empty($finance['capitaux_propres']) && !empty($finance['total_actif'])) {
                $financialData['solvency_ratio'] = round(($finance['capitaux_propres'] / $finance['total_actif']) * 100, 2);
            }

            if (!empty($finance['resultat']) && !empty($finance['chiffre_affaires'])) {
                $financialData['profitability_ratio'] = round(($finance['resultat'] / $finance['chiffre_affaires']) * 100, 2);
            }

            FinancialData::create($financialData);
            $added++;
        }

        return $added;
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
            'source_type' => 'pappers',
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
    public function enrichCompanies(iterable $companies, int $delayMs = 500): array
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

            // Pause pour respecter le rate limit
            usleep($delayMs * 1000);
        }

        return $stats;
    }
}
