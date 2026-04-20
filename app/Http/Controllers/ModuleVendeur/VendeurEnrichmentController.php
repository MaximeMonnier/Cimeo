<?php

namespace App\Http\Controllers\ModuleVendeur;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\ApiResponds;
use App\Models\Company;
use App\Services\InpiEnrichmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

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
}
