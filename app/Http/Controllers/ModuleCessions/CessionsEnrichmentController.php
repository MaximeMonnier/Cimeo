<?php

namespace App\Http\Controllers\ModuleCessions;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Identite\Portes\RegistreDuSiren;
use App\Http\Controllers\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class CessionsEnrichmentController extends Controller
{
    use ApiResponds;

    /**
     * Enrichit les lignes bodacc_scan d'un SIREN depuis l'INSEE, par la porte du domaine de
     * l'identité (ADR-013).
     *
     * POST /api/module-cessions/cessions/{siren}/enrich/sirene
     */
    public function enrichSirene(string $siren, RegistreDuSiren $registre): JsonResponse
    {
        try {
            if (! $registre->enrichir($siren)) {
                return $this->apiError('SIREN inconnu de l\'INSEE.', 404);
            }

            return $this->apiSuccess([], 'Enrichissement SIRENE effectué.');
        } catch (EchecAppelExterne $echec) {
            Log::error('Échec enrichissement SIRENE module cessions', [
                'siren' => $siren,
                'statut' => $echec->statut,
                'motif' => $echec->motif,
            ]);

            return $this->apiError('L\'INSEE ne répond pas, réessayez plus tard.', 503);
        }
    }
}
