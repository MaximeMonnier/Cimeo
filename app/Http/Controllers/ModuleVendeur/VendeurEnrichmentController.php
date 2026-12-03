<?php

namespace App\Http\Controllers\ModuleVendeur;

use App\Domaines\Scores\Portes\ScoreDuSiren;
use App\Http\Controllers\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class VendeurEnrichmentController extends Controller
{
    use ApiResponds;

    /**
     * Recalcule le score vendeur d'un SIREN par la porte des scores : la même note que la nuit, à la date d'aujourd'hui
     * (ADR-016, R53). Une note changée change la génération des scores : les pages du module Vendeur se recalculent à
     * leur première lecture, jusqu'au `vendeur:warm` suivant.
     *
     * POST /api/module-vendeur/vendeurs/{siren}/recalculate-score
     */
    public function recalculateVendeurScore(string $siren, ScoreDuSiren $porte): JsonResponse
    {
        $note = $porte->calculer($siren);

        if ($note === null) {
            return $this->apiError('Aucune note pour ce SIREN : il n\'est pas dans la population vendeur.', 404);
        }

        return $this->apiSuccess(
            ['score' => $note->score, 'level' => $note->level],
            "Score recalculé : {$note->score}/100 ({$note->level}).",
        );
    }
}
