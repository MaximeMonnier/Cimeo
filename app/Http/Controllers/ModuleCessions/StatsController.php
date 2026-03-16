<?php

namespace App\Http\Controllers\ModuleCessions;

use App\Http\Controllers\Controller;
use App\Models\BodaccScan;
use App\Models\BodaccScan2025;
use App\Models\BodaccScanJob;
use App\Models\RcsChange2025;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class StatsController extends Controller
{
    /**
     * KPIs globaux du module Détection Cessions — multi-années.
     * Une seule requête agrégée + cache 5 min.
     *
     * GET /api/module-cessions/stats?year=2025
     */
    public function index(Request $request): JsonResponse
    {
        $year     = (int) $request->get('year', 2025);
        $cacheKey = "module_cessions_stats_{$year}";

        $data = Cache::remember($cacheKey, 3600, function () use ($year) {
            // Une seule requête agrégée au lieu de COUNTs séparés
            $row = BodaccScan::selectRaw("
                COUNT(*) AS bodacc_total,
                SUM(CASE WHEN enriched_at IS NOT NULL THEN 1 ELSE 0 END) AS enriched_sirene,
                SUM(CASE WHEN inpi_enriched_at IS NOT NULL THEN 1 ELSE 0 END) AS enriched_inpi,
                SUM(CASE WHEN type_annonce = 'cession_fonds' THEN 1 ELSE 0 END) AS cessions_fonds,
                SUM(CASE WHEN type_annonce = 'modification'  THEN 1 ELSE 0 END) AS modifications,
                SUM(CASE WHEN type_annonce = 'radiation'     THEN 1 ELSE 0 END) AS radiations,
                SUM(CASE WHEN type_annonce = 'cession_fonds' AND cession_type = 'judiciaire' THEN 1 ELSE 0 END) AS cessions_judiciaires,
                SUM(CASE WHEN type_annonce = 'cession_fonds' AND cession_type = 'amiable'    THEN 1 ELSE 0 END) AS cessions_amiables
            ")->where('scan_year', $year)->first();

            $rcsTotal    = $year === 2025 ? RcsChange2025::count() : 0;
            $bodaccTotal = (int) ($row->bodacc_total ?? 0);
            $enriched    = (int) ($row->enriched_sirene ?? 0);
            $enrichedInpi = (int) ($row->enriched_inpi ?? 0);

            return [
                'total_detected'       => $bodaccTotal + $rcsTotal,
                'bodacc_total'         => $bodaccTotal,
                'cessions_fonds'       => (int) ($row->cessions_fonds ?? 0),
                'cessions_judiciaires' => (int) ($row->cessions_judiciaires ?? 0),
                'cessions_amiables'    => (int) ($row->cessions_amiables ?? 0),
                'modifications'        => (int) ($row->modifications ?? 0),
                'radiations'           => (int) ($row->radiations ?? 0),
                'rcs_changes'          => $rcsTotal,
                'enriched_sirene'      => $enriched,
                'enriched_pct'         => $bodaccTotal > 0
                    ? round($enriched / $bodaccTotal * 100, 1)
                    : 0,
                'enriched_inpi'        => $enrichedInpi,
                'enriched_inpi_pct'    => $bodaccTotal > 0
                    ? round($enrichedInpi / $bodaccTotal * 100, 1)
                    : 0,
            ];
        });

        return response()->json($data);
    }

    /**
     * Répartition mensuelle — 12 mois garantis, séries 0 si vide.
     * Une seule requête DB (GROUP BY mois + type) + cache 5 min.
     *
     * GET /api/module-cessions/stats/monthly?year=2025
     */
    public function monthly(Request $request): JsonResponse
    {
        $year     = (int) $request->get('year', 2025);
        $cacheKey = "module_cessions_monthly_{$year}";

        $result = Cache::remember($cacheKey, 3600, function () use ($year) {
            $rows = BodaccScan::selectRaw(
                'MONTH(date_publication) AS mois, type_annonce, COUNT(*) AS cnt'
            )
                ->where('scan_year', $year)
                ->groupBy(DB::raw('MONTH(date_publication)'), 'type_annonce')
                ->get();

            // Initialise 12 mois à 0
            $data = array_fill(1, 12, [
                'cession_fonds' => 0,
                'modification'  => 0,
                'radiation'     => 0,
            ]);

            foreach ($rows as $row) {
                $m = (int) $row->mois;
                if (isset($data[$m][$row->type_annonce])) {
                    $data[$m][$row->type_annonce] = (int) $row->cnt;
                }
            }

            $labels = [
                1  => 'Jan', 2  => 'Fév', 3  => 'Mar', 4  => 'Avr',
                5  => 'Mai', 6  => 'Jun', 7  => 'Jul', 8  => 'Aoû',
                9  => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Déc',
            ];

            $out = [];
            for ($m = 1; $m <= 12; $m++) {
                $out[] = [
                    'month'          => $labels[$m],
                    'cessions_fonds' => $data[$m]['cession_fonds'],
                    'modifications'  => $data[$m]['modification'],
                    'radiations'     => $data[$m]['radiation'],
                ];
            }

            return $out;
        });

        return response()->json($result);
    }

    /**
     * Stats synthétiques pour la page Guide (footer dynamique).
     *
     * GET /api/module-cessions/stats/guide
     */
    public function guide(): JsonResponse
    {
        $data = Cache::remember('module_cessions_guide', 300, function () {
            $total       = BodaccScan2025::count();
            $cessions    = BodaccScan2025::where('type_annonce', 'cession_fonds')->count();
            $enriched    = BodaccScan2025::whereNotNull('enriched_at')->count();
            $enrichedInpi = BodaccScan2025::whereNotNull('inpi_enriched_at')->count();
            $lastDate    = BodaccScan2025::max('date_publication');

            return [
                'total_cessions'      => $cessions,
                'enriched_sirene_pct' => $total > 0 ? round($enriched / $total * 100, 1) : 0,
                'enriched_inpi_pct'   => $cessions > 0 ? round($enrichedInpi / $cessions * 100, 1) : 0,
                'enriched_inpi'       => $enrichedInpi,
                'derniere_synchro'    => $lastDate ? (string) $lastDate : null,
                'nb_cessions_2025'    => $cessions,
            ];
        });

        return response()->json($data);
    }

    /**
     * État des jobs de scan BODACC — toutes années confondues.
     * Utilisé pour les barres de progression multi-années.
     *
     * GET /api/module-cessions/scan-jobs
     */
    public function scanJobs(): JsonResponse
    {
        $jobs = BodaccScanJob::orderBy('scan_year', 'desc')
            ->orderBy('type_annonce')
            ->get([
                'id', 'scan_year', 'type_annonce', 'status',
                'last_page_processed', 'total_pages', 'total_records_found',
                'started_at', 'completed_at', 'error_message', 'updated_at',
            ]);

        return response()->json($jobs);
    }
}
