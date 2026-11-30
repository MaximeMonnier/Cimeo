<?php

namespace App\Http\Controllers\ModuleVendeur;

use App\Http\Controllers\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use App\Services\Scoring\VendeurScorer;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class VendeurEnrichmentController extends Controller
{
    use ApiResponds;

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
            $cutoff = now()->subMonths(24)->format('Y-m-d');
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
                    'score' => $result->score,
                    'level' => $result->level,
                    'confidence' => $result->confidence,
                    'details' => json_encode($result->criteria),
                    'recommendation' => $result->recommendation,
                    'calculated_at' => now(),
                    'updated_at' => now(),
                    'created_at' => DB::table('vendeur_scores')->where('siren', $siren)->exists()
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
}
