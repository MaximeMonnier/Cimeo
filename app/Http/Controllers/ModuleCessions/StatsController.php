<?php

namespace App\Http\Controllers\ModuleCessions;

use App\Http\Controllers\Controller;
use App\Models\BodaccScan2025;
use App\Models\BodaccScanJob;
use App\Models\RcsChange2025;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class StatsController extends Controller
{
    /**
     * KPIs globaux du module Détection Cessions 2025.
     *
     * GET /api/module-cessions/stats
     */
    public function index(): JsonResponse
    {
        $bodaccTotal = BodaccScan2025::count();
        $rcsTotal    = RcsChange2025::count();
        $enriched    = BodaccScan2025::whereNotNull('enriched_at')->count();

        $cessions    = BodaccScan2025::where('type_annonce', 'cession_fonds')->count();
        $modifs      = BodaccScan2025::where('type_annonce', 'modification')->count();
        $radiations  = BodaccScan2025::where('type_annonce', 'radiation')->count();

        return response()->json([
            'total_detected'  => $bodaccTotal + $rcsTotal,
            'bodacc_total'    => $bodaccTotal,
            'cessions_fonds'  => $cessions,
            'modifications'   => $modifs,
            'radiations'      => $radiations,
            'rcs_changes'     => $rcsTotal,
            'enriched_sirene' => $enriched,
            'enriched_pct'    => $bodaccTotal > 0
                ? round($enriched / $bodaccTotal * 100, 1)
                : 0,
        ]);
    }

    /**
     * Répartition mensuelle 2025 — 12 mois garantis, séries 0 si vide.
     * Une seule requête DB (GROUP BY mois + type).
     *
     * GET /api/module-cessions/stats/monthly
     */
    public function monthly(): JsonResponse
    {
        $rows = BodaccScan2025::selectRaw(
            'MONTH(date_publication) AS mois, type_annonce, COUNT(*) AS cnt'
        )
            ->whereYear('date_publication', 2025)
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

        $result = [];
        for ($m = 1; $m <= 12; $m++) {
            $result[] = [
                'month'          => $labels[$m],
                'cessions_fonds' => $data[$m]['cession_fonds'],
                'modifications'  => $data[$m]['modification'],
                'radiations'     => $data[$m]['radiation'],
            ];
        }

        return response()->json($result);
    }

    /**
     * Stats synthétiques pour la page Guide (footer dynamique).
     *
     * GET /api/module-cessions/stats/guide
     */
    public function guide(): JsonResponse
    {
        $total    = BodaccScan2025::count();
        $cessions = BodaccScan2025::where('type_annonce', 'cession_fonds')->count();
        $enriched = BodaccScan2025::whereNotNull('enriched_at')->count();
        $lastDate = BodaccScan2025::max('date_publication');

        return response()->json([
            'total_cessions'      => $cessions,
            'enriched_sirene_pct' => $total > 0 ? round($enriched / $total * 100, 1) : 0,
            'derniere_synchro'    => $lastDate ? (string) $lastDate : null,
            'nb_cessions_2025'    => $cessions,
        ]);
    }

    /**
     * État des jobs de scan BODACC pour l'année 2025.
     * Utilisé pour la barre de progression + auto-refresh.
     *
     * GET /api/module-cessions/scan-jobs
     */
    public function scanJobs(): JsonResponse
    {
        $jobs = BodaccScanJob::where('scan_year', 2025)
            ->orderBy('type_annonce')
            ->get([
                'id', 'scan_year', 'type_annonce', 'status',
                'last_page_processed', 'total_pages', 'total_records_found',
                'started_at', 'completed_at', 'error_message', 'updated_at',
            ]);

        return response()->json($jobs);
    }
}
