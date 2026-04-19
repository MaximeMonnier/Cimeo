<?php

namespace App\Http\Controllers\ModuleCessions;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\ApiResponds;
use App\Services\BodaccScanService;
use App\Services\InpiEnrichmentService;
use Illuminate\Http\JsonResponse;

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
            return $this->apiError('Erreur lors de l\'enrichissement SIRENE : ' . $e->getMessage(), 500);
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
                return $this->apiError('Erreur INPI : ' . $result['error'], 500);
            }

            if ($result['not_found']) {
                return $this->apiError('SIREN introuvable dans le RNE (INPI).', 404);
            }

            return $this->apiSuccess([], 'Enrichissement INPI effectué.');
        } catch (\Exception $e) {
            return $this->apiError('Erreur lors de l\'enrichissement INPI : ' . $e->getMessage(), 500);
        }
    }
}
