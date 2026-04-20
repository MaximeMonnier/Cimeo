<?php

namespace App\Http\Controllers\ModuleVendeur;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\ApiResponds;
use App\Models\Company;
use App\Services\AnnuaireEntreprisesService;
use App\Services\Company\CompanySynchronizer;
use App\Services\InpiEnrichmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
