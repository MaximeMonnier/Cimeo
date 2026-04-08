<?php

namespace App\Services;

use App\Http\Integrations\AnnuaireEntreprises\AnnuaireEntreprisesConnector;
use App\Http\Integrations\AnnuaireEntreprises\Requests\GetCompanyRequest;
use App\Models\Company;
use App\Models\CompanyOfficer;
use App\Services\Traits\EnrichesCompaniesBatch;
use App\Services\Traits\HandlesNetworkErrors;
use App\Services\Traits\LogsEnrichment;
use Illuminate\Support\Facades\Log;

/**
 * Service d'enrichissement via l'API Annuaire Entreprises (data.gouv.fr)
 *
 * Source gratuite et illimitée (200 req/min)
 * Fournit: effectifs précis, adresse complète, dates clés, NAF détaillé
 */
class AnnuaireEntreprisesService
{
    use HandlesNetworkErrors;
    use LogsEnrichment;
    use EnrichesCompaniesBatch;

    protected AnnuaireEntreprisesConnector $connector;

    public function __construct()
    {
        $this->connector = new AnnuaireEntreprisesConnector();
    }

    protected function getEnrichmentSourceType(): string
    {
        return 'annuaire';
    }

    protected function getRateDelayMs(): int
    {
        return 300; // 300ms = 200 req/min max
    }

    /**
     * Retourne le premier résultat brut de l'API pour un SIREN donné, ou null.
     * Utilisé pour la recherche ponctuelle sans modèle Company (ex: CompanyLookupController).
     */
    public function getFirstResultBySiren(string $siren): ?array
    {
        try {
            $request = new GetCompanyRequest($siren);
            $request->config()->merge(['timeout' => 8]);
            $response = $this->connector->send($request);

            if (! $response->successful()) {
                return null;
            }

            $results = $response->json('results') ?? [];

            return $results[0] ?? null;
        } catch (\Throwable) {
            return null;
        }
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
                $request  = new GetCompanyRequest($company->siren);
                $response = $this->connector->send($request);

                if (!$response->successful()) {
                    $errorMsg = "API error: {$response->status()}";

                    // Retry on 5xx server errors or 429 rate limit
                    if ($response->status() >= 500 || $response->status() === 429) {
                        if ($attempt < $maxRetries) {
                            usleep($attempt * 500000); // 500ms, 1s, 1.5s
                            continue;
                        }
                    }

                    $this->logEnrichment($company, 'failed', 0, 0, 0, $errorMsg, $startTime);
                    return false;
                }

                $data = $response->json();

                if (empty($data['results']) || count($data['results']) === 0) {
                    $this->logEnrichment($company, 'failed', 0, 0, 0, "No results found for SIREN {$company->siren}", $startTime);
                    return false;
                }

                $updated = $this->updateCompanyData($company, $data['results'][0]);

                $this->logEnrichment($company, 'success', 0, $updated, 0, null, $startTime);

                return true;

            } catch (\Throwable $e) {
                $lastError = $e->getMessage();

                if ($this->isNetworkError($e) && $attempt < $maxRetries) {
                    Log::warning("Annuaire API network error for {$company->siren}, retrying ({$attempt}/{$maxRetries})", [
                        'error' => $e->getMessage(),
                    ]);
                    usleep($attempt * 500000);
                    continue;
                }

                Log::error("Annuaire Entreprises enrichment failed for {$company->siren}", [
                    'error'    => $e->getMessage(),
                    'trace'    => $e->getTraceAsString(),
                    'attempts' => $attempt,
                ]);

                $this->logEnrichment($company, 'failed', 0, 0, 0, $lastError, $startTime);
                return false;
            }
        }

        $this->logEnrichment($company, 'failed', 0, 0, 0, $lastError ?? 'Max retries exceeded', $startTime);
        return false;
    }

    /**
     * Met à jour les données de l'entreprise depuis un enregistrement Annuaire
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
        if (isset($data['tranche_effectif_salarie'])) {
            $company->effectifs = $this->mapEffectifTranche($data['tranche_effectif_salarie']);
            $updates++;
        }

        // Caractère employeur (N = non employeur → effectifs = 0 si pas de tranche)
        if (isset($data['caractere_employeur'])) {
            if ($data['caractere_employeur'] === 'N' && !isset($data['tranche_effectif_salarie'])) {
                $company->effectifs = 0;
                $updates++;
            }
        }

        // Nombre d'établissements ouverts (colonne unsignedTinyInteger, max 255)
        if (isset($data['nombre_etablissements_ouverts'])) {
            $company->nb_etablissements = min(255, (int) $data['nombre_etablissements_ouverts']);
            $updates++;
        }

        if ($updates > 0) {
            $company->save();
        }

        // Dirigeants (personne physique, hors commissaires aux comptes)
        if (!empty($data['dirigeants']) && is_array($data['dirigeants'])) {
            $this->syncOfficers($company, $data['dirigeants']);
        }

        return $updates;
    }

    /**
     * Synchronise les dirigeants depuis l'Annuaire Entreprises.
     * Remplace les enregistrements source='annuaire' existants.
     */
    protected function syncOfficers(Company $company, array $dirigeants): void
    {
        $excluded = [
            'Commissaire aux comptes titulaire',
            'Commissaire aux comptes suppléant',
        ];

        $toInsert = [];

        foreach ($dirigeants as $d) {
            if (($d['type_dirigeant'] ?? '') !== 'personne physique') {
                continue;
            }
            if (in_array($d['qualite'] ?? '', $excluded, true)) {
                continue;
            }

            $prenoms = trim($d['prenoms'] ?? '');
            $nom     = trim($d['nom'] ?? '');
            $fullName = trim($prenoms . ' ' . $nom);

            if (empty($fullName)) {
                continue;
            }

            $toInsert[] = [
                'company_id' => $company->id,
                'source'     => 'annuaire',
                'name'       => $fullName,
                'role'       => $d['qualite'] ?? 'Dirigeant',
                'role_type'  => 'executive',
                'type'       => 'pp',
                'nationality' => $d['nationalite'] ?? null,
                'is_active'  => true,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        if (empty($toInsert)) {
            return;
        }

        // Remplace les dirigeants annuaire existants pour cette entreprise
        CompanyOfficer::where('company_id', $company->id)
            ->where('source', 'annuaire')
            ->delete();

        CompanyOfficer::insert($toInsert);
    }

    /**
     * Convertit la tranche d'effectifs INSEE en nombre approximatif de salariés
     */
    protected function mapEffectifTranche(string $tranche): int
    {
        return match ($tranche) {
            'NN' => 0,    // Non employeur
            '00' => 0,    // 0 salarié
            '01' => 1,    // 1-2
            '02' => 5,    // 3-5
            '03' => 7,    // 6-9
            '11' => 12,   // 10-19
            '12' => 35,   // 20-49
            '21' => 75,   // 50-99
            '22' => 150,  // 100-199
            '31' => 300,  // 200-249
            '32' => 375,  // 250-499
            '41' => 750,  // 500-999
            '42' => 1500, // 1 000-1 999
            '51' => 3500, // 2 000-4 999
            '52' => 7500, // 5 000-9 999
            '53' => 10000, // 10 000+
            default => 0,
        };
    }
}
