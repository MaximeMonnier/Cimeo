<?php

namespace App\Services;

use App\Http\Integrations\Pappers\PappersConnector;
use App\Http\Integrations\Pappers\Requests\GetCompanyRequest;
use App\Models\Company;
use App\Models\CompanyOfficer;
use App\Models\FinancialData;
use App\Services\Traits\HandlesNetworkErrors;
use App\Services\Traits\LogsEnrichment;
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
 *
 * Coût : ~0.10€/appel — ne pas enrichir en masse sans contrôle du budget.
 */
class PappersService
{
    use HandlesNetworkErrors;
    use LogsEnrichment;

    // Pas de EnrichesCompaniesBatch : enrichCompanies() accepte un $delayMs configurable
    // via l'option --delay de la commande opportunities:enrich

    protected PappersConnector $connector;

    public function __construct()
    {
        $this->connector = new PappersConnector();
    }

    protected function getEnrichmentSourceType(): string
    {
        return 'pappers';
    }

    /**
     * Enrichit une entreprise avec les données Pappers
     */
    public function enrichCompany(Company $company, int $maxRetries = 3): bool
    {
        $startTime = microtime(true);
        $stats     = ['added' => 0, 'updated' => 0];

        if (empty($company->siren) || strlen($company->siren) !== 9) {
            $this->logEnrichment($company, 'failed', 0, 0, 0, 'Invalid or missing SIREN', $startTime);
            return false;
        }

        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            try {
                $request  = new GetCompanyRequest($company->siren);
                $response = $this->connector->send($request);

                if (!$response->successful()) {
                    $errorMsg = "API error: {$response->status()}";

                    if ($response->status() >= 500 || $response->status() === 429) {
                        if ($attempt < $maxRetries) {
                            usleep($attempt * 1000000); // 1s, 2s, 3s
                            continue;
                        }
                    }

                    $this->logEnrichment($company, 'failed', 0, 0, 0, $errorMsg, $startTime);
                    return false;
                }

                $data = $response->json();

                if (empty($data) || !isset($data['siren'])) {
                    $this->logEnrichment($company, 'failed', 0, 0, 0, "No data found for SIREN {$company->siren}", $startTime);
                    return false;
                }

                DB::beginTransaction();
                try {
                    $stats['updated'] += $this->updateCompanyData($company, $data);

                    if (isset($data['representants']) && is_array($data['representants'])) {
                        $stats['added'] += $this->extractOfficers($company, $data['representants']);
                    }

                    if (isset($data['finances']) && is_array($data['finances'])) {
                        $stats['added'] += $this->extractFinancialData($company, $data['finances']);
                    }

                    DB::commit();
                } catch (\Throwable $e) {
                    DB::rollBack();
                    throw $e;
                }

                $this->logEnrichment($company, 'success', $stats['added'], $stats['updated'], 0, null, $startTime);

                return true;

            } catch (\Throwable $e) {
                $lastError = $e->getMessage();

                if ($this->isNetworkError($e) && $attempt < $maxRetries) {
                    Log::warning("Pappers API network error for {$company->siren}, retrying ({$attempt}/{$maxRetries})", [
                        'error' => $e->getMessage(),
                    ]);
                    usleep($attempt * 1000000);
                    continue;
                }

                Log::error("Pappers enrichment failed for {$company->siren}", [
                    'error'    => $e->getMessage(),
                    'trace'    => $e->getTraceAsString(),
                    'attempts' => $attempt,
                ]);

                $this->logEnrichment($company, 'failed', 0, 0, 0, $lastError, $startTime);
                return false;
            }
        }

        return false;
    }

    /**
     * Met à jour les données de base de l'entreprise
     */
    protected function updateCompanyData(Company $company, array $data): int
    {
        $updates = 0;

        if (isset($data['nom_entreprise']) && !empty($data['nom_entreprise'])) {
            $company->name = $data['nom_entreprise'];
            $updates++;
        }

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

        if (isset($data['code_naf'])) {
            $company->naf_code = $data['code_naf'];
            $updates++;
        }

        if (isset($data['libelle_code_naf'])) {
            $company->ape_label = $data['libelle_code_naf'];
            $updates++;
        }

        if (isset($data['forme_juridique'])) {
            $company->legal_form = $data['forme_juridique'];
            $updates++;
        }

        if (isset($data['capital'])) {
            $company->capital = $data['capital'];
            $updates++;
        }

        if (isset($data['date_creation'])) {
            $company->creation_date = $data['date_creation'];
            $updates++;
        }

        if (isset($data['statut_rcs'])) {
            $company->status = strtolower($data['statut_rcs']) === 'inscrit' ? 'active' : 'closed';
            $updates++;
        }

        if (isset($data['effectif_min']) && isset($data['effectif_max'])) {
            $company->effectifs = (int) round(($data['effectif_min'] + $data['effectif_max']) / 2);
            $updates++;
        } elseif (isset($data['effectif_min'])) {
            $company->effectifs = $data['effectif_min'];
            $updates++;
        }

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

        CompanyOfficer::where('company_id', $company->id)
            ->where('source', 'pappers')
            ->delete();

        foreach ($representants as $rep) {
            if (empty($rep['nom_complet']) && empty($rep['nom']) && empty($rep['prenom'])) {
                continue;
            }

            $type     = isset($rep['personne_morale']) && $rep['personne_morale'] === true ? 'pm' : 'pp';
            $roleType = $this->determineRoleType($rep['qualite'] ?? 'Dirigeant');

            $officerData = [
                'company_id'       => $company->id,
                'name'             => $rep['nom_complet'] ?? ($rep['prenom'] . ' ' . $rep['nom']),
                'role'             => $rep['qualite'] ?? 'Dirigeant',
                'role_type'        => $roleType,
                'type'             => $type,
                'appointment_date' => $rep['date_prise_de_poste'] ?? null,
                'removal_date'     => $rep['date_fin_de_poste'] ?? null,
                'nationality'      => $rep['nationalite'] ?? null,
                'birth_date'       => $rep['date_de_naissance'] ?? null,
                'is_active'        => empty($rep['date_fin_de_poste']),
                'source'           => 'pappers',
            ];

            if (isset($rep['adresse_ligne_1'])) {
                $officerData['address'] = $rep['adresse_ligne_1'];
            }

            CompanyOfficer::create($officerData);
            $added++;
        }

        return $added;
    }

    /**
     * Détermine le type de rôle basé sur la qualité du représentant
     */
    protected function determineRoleType(string $qualite): string
    {
        $q = strtolower($qualite);

        if (str_contains($q, 'liquidat') || str_contains($q, 'syndic') || str_contains($q, 'mandataire')) {
            return 'officer';
        }

        if (str_contains($q, 'juge')) {
            return 'legal';
        }

        if (str_contains($q, 'administrateur') || str_contains($q, 'conseil')) {
            return 'board';
        }

        return 'executive'; // PDG, DG, Directeur, Gérant…
    }

    /**
     * Extrait et sauvegarde les données financières
     *
     * Note : !empty() protège implicitement contre la division par zéro
     * (empty(0) === true → ratios non calculés si dénominateur = 0).
     * Les guards explicites > 0 ci-dessous rendent cette intention visible.
     */
    protected function extractFinancialData(Company $company, array $finances): int
    {
        $added = 0;

        FinancialData::where('company_id', $company->id)
            ->where('source', 'pappers')
            ->delete();

        foreach ($finances as $finance) {
            if (empty($finance['annee']) && empty($finance['date_cloture_exercice'])) {
                continue;
            }

            $financialData = [
                'company_id'      => $company->id,
                'fiscal_year'     => $finance['annee'] ?? null,
                'fiscal_year_end' => $finance['date_cloture_exercice'] ?? null,
                'revenue'         => $finance['chiffre_affaires'] ?? null,
                'gross_profit'    => $finance['resultat_exploitation'] ?? null,
                'gross_result'    => $finance['resultat_courant_avant_impots'] ?? null,
                'profit'          => $finance['resultat'] ?? null,
                'ebitda'          => $finance['excedent_brut_exploitation'] ?? null,
                'total_assets'    => $finance['total_actif'] ?? null,
                'total_liabilities' => $finance['total_passif'] ?? null,
                'equity'          => $finance['capitaux_propres'] ?? null,
                'employees'       => $finance['effectif'] ?? null,
                'source'          => 'pappers',
            ];

            // Ratio d'endettement : total_passif / total_actif
            // Guard > 0 explicite pour éviter toute division par zéro
            $totalActif = $finance['total_actif'] ?? 0;
            if ($totalActif > 0 && !empty($finance['total_passif'])) {
                $financialData['debt_ratio'] = round(($finance['total_passif'] / $totalActif) * 100, 2);
            }

            // Ratio de solvabilité : capitaux_propres / total_actif
            if ($totalActif > 0 && !empty($finance['capitaux_propres'])) {
                $financialData['solvency_ratio'] = round(($finance['capitaux_propres'] / $totalActif) * 100, 2);
            }

            // Ratio de rentabilité : resultat / chiffre_affaires
            $ca = $finance['chiffre_affaires'] ?? 0;
            if ($ca > 0 && !empty($finance['resultat'])) {
                $financialData['profitability_ratio'] = round(($finance['resultat'] / $ca) * 100, 2);
            }

            FinancialData::create($financialData);
            $added++;
        }

        return $added;
    }

    /**
     * Enrichit plusieurs entreprises en batch.
     *
     * Signature étendue par rapport au trait EnrichesCompaniesBatch :
     * le $delayMs est configurable via l'option --delay de opportunities:enrich.
     *
     * @param  iterable<Company>  $companies
     * @return array{total: int, success: int, failed: int}
     */
    public function enrichCompanies(iterable $companies, int $delayMs = 500): array
    {
        $stats   = ['total' => 0, 'success' => 0, 'failed' => 0];
        $counter = 0;

        foreach ($companies as $company) {
            // Reconnexion BDD toutes les 100 entrées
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

            usleep($delayMs * 1000);
        }

        return $stats;
    }
}
