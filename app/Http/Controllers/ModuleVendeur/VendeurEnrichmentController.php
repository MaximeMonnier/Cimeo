<?php

namespace App\Http\Controllers\ModuleVendeur;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\ApiResponds;
use App\Models\Company;
use App\Services\AnnuaireEntreprisesService;
use App\Services\Company\CompanySynchronizer;
use App\Services\InfogreffeService;
use App\Services\InpiEnrichmentService;
use App\Services\Scoring\VendeurScorer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

class VendeurEnrichmentController extends Controller
{
    use ApiResponds;

    /**
     * Enrichit un SIREN vendeur via l'API INPI (RNE).
     * - enrichSiren()   → table bodacc_scan (date_naissance_dirigeant)
     * - enrichCompany() → table companies   (capital_social, forme_juridique)
     *
     * POST /api/module-vendeur/vendeurs/{siren}/enrich/inpi
     */
    public function enrichInpi(string $siren, InpiEnrichmentService $service): JsonResponse
    {
        try {
            $result = $service->enrichSiren($siren, force: true);

            if ($result['error']) {
                Log::error('Échec enrichissement INPI module vendeur (bodacc_scan)', [
                    'siren' => $siren,
                    'error' => $result['error'],
                ]);

                return $this->apiError('Erreur lors de l\'enrichissement INPI.', 500);
            }

            if ($result['not_found']) {
                return $this->apiError('SIREN introuvable dans le RNE (INPI).', 404);
            }

            // Enrichit aussi la table companies si l'entreprise est connue
            $company = Company::where('siren', $siren)->whereNull('deleted_at')->first();
            if ($company) {
                $service->enrichCompany($company, force: true);
            }

            return $this->apiSuccess([], 'Enrichissement INPI effectué.');
        } catch (\Exception $e) {
            Log::error('Exception enrichissement INPI module vendeur', [
                'siren'     => $siren,
                'exception' => $e,
            ]);

            return $this->apiError('Erreur lors de l\'enrichissement INPI.', 500);
        }
    }

    /**
     * Enrichissement Annuaire Entreprises pour un vendeur potentiel.
     * Crée la company dans la BDD si elle n'existe pas encore.
     *
     * POST /api/module-vendeur/vendeurs/{siren}/enrich/annuaire
     */
    public function enrichVendeurAnnuaire(
        string $siren,
        Request $request,
        CompanySynchronizer $sync,
        AnnuaireEntreprisesService $annuaire
    ): JsonResponse {
        $key = 'enrich_vendeur_annuaire:' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 20)) {
            return $this->apiError('Trop de requêtes. Réessayez dans un instant.', 429);
        }
        RateLimiter::hit($key, 60);

        try {
            $company = Company::where('siren', $siren)->whereNull('deleted_at')->first();
            if (! $company) {
                $company = $sync->sync($siren);
            }

            $success = $annuaire->enrichCompany($company);

            return $this->apiSuccess([], $success ? 'Données Annuaire mises à jour.' : 'Aucune donnée trouvée dans l\'Annuaire.');
        } catch (\Exception $e) {
            Log::error('Exception enrichissement Annuaire vendeur', ['siren' => $siren, 'exception' => $e]);
            return $this->apiError('Erreur lors de l\'enrichissement Annuaire.', 500);
        }
    }

    /**
     * Enrichissement Infogreffe pour un vendeur potentiel.
     * Ajoute les comptes annuels (CA, résultat) dans financial_data.
     * Crée la company dans la BDD si elle n'existe pas encore.
     *
     * POST /api/module-vendeur/vendeurs/{siren}/enrich/infogreffe
     */
    public function enrichVendeurInfogreffe(
        string $siren,
        Request $request,
        CompanySynchronizer $sync,
        InfogreffeService $infogreffe
    ): JsonResponse {
        $key = 'enrich_vendeur_infogreffe:' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 20)) {
            return $this->apiError('Trop de requêtes. Réessayez dans un instant.', 429);
        }
        RateLimiter::hit($key, 60);

        try {
            $company = Company::where('siren', $siren)->whereNull('deleted_at')->first();
            if (! $company) {
                $company = $sync->sync($siren);
            }

            $success = $infogreffe->enrichCompany($company);

            return $this->apiSuccess(
                [],
                $success ? 'Comptes annuels Infogreffe mis à jour.' : 'Aucune donnée trouvée sur Infogreffe.'
            );
        } catch (\Exception $e) {
            Log::error('Exception enrichissement Infogreffe vendeur', ['siren' => $siren, 'exception' => $e]);
            return $this->apiError('Erreur lors de l\'enrichissement Infogreffe.', 500);
        }
    }

    /**
     * Recalcule le score de probabilité de cession pour un vendeur potentiel.
     * Relit les données depuis bodacc_scan + companies et persiste dans vendeur_scores.
     *
     * POST /api/module-vendeur/vendeurs/{siren}/recalculate-score
     */
    public function recalculateVendeurScore(string $siren, VendeurScorer $scorer): JsonResponse
    {
        try {
            // Charger les données depuis bodacc_scan (même structure que CalculateVendeurScoresCommand)
            $cutoff    = now()->subMonths(24)->format('Y-m-d');
            $scanYears = collect(range(now()->year - 2, now()->year))->all();
            $cessionSub = DB::table('bodacc_scan')
                ->selectRaw('DISTINCT siren AS cs')
                ->where('type_annonce', 'cession_fonds')
                ->whereIn('scan_year', [2024, 2025])
                ->whereNotNull('siren')
                ->where('siren', '!=', '');

            $data = DB::table('bodacc_scan AS m')
                ->leftJoinSub($cessionSub, 'cessed', fn ($j) => $j->on('cessed.cs', '=', 'm.siren'))
                ->leftJoin('companies AS c', fn ($j) => $j->on('c.siren', '=', 'm.siren')->whereNull('c.deleted_at'))
                ->where('m.siren', $siren)
                ->where('m.type_annonce', 'modification')
                ->whereIn('m.scan_year', $scanYears)
                ->where('m.date_publication', '>=', $cutoff)
                ->whereNull('cessed.cs')
                ->select([
                    'm.siren',
                    DB::raw('MAX(m.nom_dirigeant)            AS nom_dirigeant'),
                    DB::raw('MAX(m.date_naissance_dirigeant) AS date_naissance_dirigeant'),
                    DB::raw('MAX(m.date_creation_entreprise) AS date_creation_entreprise'),
                    DB::raw('MAX(m.code_naf)                 AS code_naf'),
                    DB::raw('COUNT(DISTINCT m.id)            AS nb_signaux'),
                    DB::raw("GROUP_CONCAT(DISTINCT
                        CASE
                            WHEN LOWER(COALESCE(m.bodacc_raw, '')) LIKE '%dirigeant%'
                              OR LOWER(COALESCE(m.bodacc_raw, '')) LIKE '%administrat%'
                              OR LOWER(COALESCE(m.bodacc_raw, '')) LIKE '%gérant%'
                                THEN 'direction'
                            WHEN LOWER(COALESCE(m.bodacc_raw, '')) LIKE '%capital%'
                                THEN 'capital'
                            WHEN LOWER(COALESCE(m.bodacc_raw, '')) LIKE '%siège%'
                              OR LOWER(COALESCE(m.bodacc_raw, '')) LIKE '%siege%'
                                THEN 'siege'
                            WHEN LOWER(COALESCE(m.bodacc_raw, '')) LIKE '%activit%'
                                THEN 'activite'
                            ELSE 'autre'
                        END
                    ) AS types_signaux"),
                    DB::raw('MAX(c.id)                       AS company_id'),
                ])
                ->groupBy('m.siren')
                ->first();

            if (! $data) {
                return $this->apiError('Aucune donnée trouvée pour ce SIREN.', 404);
            }

            $result = $scorer->score((array) $data);

            // Persister dans vendeur_scores
            DB::table('vendeur_scores')->updateOrInsert(
                ['siren' => $siren],
                [
                    'score'          => $result->score,
                    'level'          => $result->level,
                    'confidence'     => $result->confidence,
                    'details'        => json_encode($result->criteria),
                    'recommendation' => $result->recommendation,
                    'calculated_at'  => now(),
                    'updated_at'     => now(),
                    'created_at'     => DB::table('vendeur_scores')->where('siren', $siren)->exists()
                        ? DB::raw('created_at')
                        : now(),
                ]
            );

            return $this->apiSuccess(
                ['score' => $result->score, 'level' => $result->level],
                "Score recalculé : {$result->score}/100 ({$result->level})."
            );
        } catch (\Exception $e) {
            Log::error('Exception recalcul score vendeur', ['siren' => $siren, 'exception' => $e]);
            return $this->apiError('Erreur lors du recalcul du score.', 500);
        }
    }

    /**
     * Enrichissement Annuaire Entreprises pour un acheteur.
     * Crée la company dans la BDD si elle n'existe pas encore.
     *
     * POST /api/module-vendeur/acquereurs/{siren}/enrich/annuaire
     */
    public function enrichAcquereurAnnuaire(
        string $siren,
        Request $request,
        CompanySynchronizer $sync,
        AnnuaireEntreprisesService $annuaire
    ): JsonResponse {
        $key = 'enrich_acquereur_annuaire:' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 20)) {
            return $this->apiError('Trop de requêtes. Réessayez dans un instant.', 429);
        }
        RateLimiter::hit($key, 60);

        try {
            $company = Company::where('siren', $siren)->whereNull('deleted_at')->first();
            if (! $company) {
                $company = $sync->sync($siren);
            }

            $success = $annuaire->enrichCompany($company);

            return $this->apiSuccess([], $success ? 'Données Annuaire mises à jour.' : 'Aucune donnée trouvée dans l\'Annuaire.');
        } catch (\Exception $e) {
            Log::error('Exception enrichissement Annuaire acquereur', ['siren' => $siren, 'exception' => $e]);
            return $this->apiError('Erreur lors de l\'enrichissement Annuaire.', 500);
        }
    }

    /**
     * Enrichissement INPI pour un acheteur.
     * Crée la company dans la BDD si elle n'existe pas encore.
     *
     * POST /api/module-vendeur/acquereurs/{siren}/enrich/inpi
     */
    public function enrichAcquereurInpi(
        string $siren,
        Request $request,
        CompanySynchronizer $sync,
        InpiEnrichmentService $inpi
    ): JsonResponse {
        $key = 'enrich_acquereur_inpi:' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            return $this->apiError('Trop de requêtes INPI. Réessayez dans un instant.', 429);
        }
        RateLimiter::hit($key, 60);

        try {
            $company = Company::where('siren', $siren)->whereNull('deleted_at')->first();
            if (! $company) {
                $company = $sync->sync($siren);
            }

            $result = $inpi->enrichCompany($company, force: true);

            if (isset($result['error']) && $result['error']) {
                return $this->apiError('Erreur lors de l\'enrichissement INPI.', 500);
            }
            if (isset($result['not_found']) && $result['not_found']) {
                return $this->apiError('SIREN introuvable dans le RNE (INPI).', 404);
            }

            return $this->apiSuccess([], 'Enrichissement INPI effectué.');
        } catch (\Exception $e) {
            Log::error('Exception enrichissement INPI acquereur', ['siren' => $siren, 'exception' => $e]);
            return $this->apiError('Erreur lors de l\'enrichissement INPI.', 500);
        }
    }
}
