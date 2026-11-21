<?php

namespace App\Http\Controllers\ModuleCessions;

use App\Http\Controllers\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use App\Services\BodaccScanService;
use App\Services\InpiEnrichmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class CessionsEnrichmentController extends Controller
{
    use ApiResponds;

    /**
     * Enrichit un SIREN bodacc_scan via l'API SIRENE (INSEE).
     *
     * POST /api/module-cessions/cessions/{siren}/enrich/sirene
     */
    public function enrichSirene(string $siren, BodaccScanService $service): JsonResponse
    {
        try {
            $service->enrichWithSirene($siren, allYears: true);

            return $this->apiSuccess([], 'Enrichissement SIRENE effectué.');
        } catch (\Exception $e) {
            Log::error('Échec enrichissement SIRENE module cessions', [
                'siren' => $siren,
                'exception' => $e,
            ]);

            return $this->apiError('Erreur lors de l\'enrichissement SIRENE.', 500);
        }
    }

    /**
     * Enrichit un SIREN bodacc_scan via l'API INPI (RNE).
     *
     * POST /api/module-cessions/cessions/{siren}/enrich/inpi
     */
    public function enrichInpi(string $siren, InpiEnrichmentService $service): JsonResponse
    {
        try {
            $result = $service->enrichSiren($siren, force: true);

            if ($result['error']) {
                Log::error('Échec enrichissement INPI module cessions', [
                    'siren' => $siren,
                    'error' => $result['error'],
                ]);

                return $this->apiError('Erreur lors de l\'enrichissement INPI.', 500);
            }

            if ($result['not_found']) {
                return $this->apiError('SIREN introuvable dans le RNE (INPI).', 404);
            }

            return $this->apiSuccess([], 'Enrichissement INPI effectué.');
        } catch (\Exception $e) {
            Log::error('Exception enrichissement INPI module cessions', [
                'siren' => $siren,
                'exception' => $e,
            ]);

            return $this->apiError('Erreur lors de l\'enrichissement INPI.', 500);
        }
    }
}
