<?php

namespace App\Http\Controllers\ModuleCessions;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\ApiResponds;
use App\Models\BodaccScan;
use App\Models\BodaccScan2025;
use App\Models\BodaccScanJob;
use App\Models\RcsChange2025;
use App\Models\ScanHistory;
use App\Repository\CessionsRepository;
use App\Support\CacheKeys;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class StatsController extends Controller
{
    use ApiResponds;
    /**
     * KPIs globaux du module Détection Cessions — multi-années.
     * Une seule requête agrégée + cache 5 min.
     *
     * GET /api/module-cessions/stats?year=2025
     */
    public function index(Request $request): JsonResponse
    {
        $year     = (int) $request->get('year', 2025);
        $cacheKey = CacheKeys::cessionsStats($year);

        $data = Cache::remember($cacheKey, CacheKeys::TTL_MEDIUM, function () use ($year) {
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

        return $this->apiSuccess($data);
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
        $cacheKey = CacheKeys::cessionsMonthly($year);

        $result = Cache::remember($cacheKey, CacheKeys::TTL_MEDIUM, function () use ($year) {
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

        return $this->apiSuccess(['data' => $result]);
    }

    /**
     * Stats synthétiques pour la page Guide (footer dynamique).
     *
     * GET /api/module-cessions/stats/guide
     */
    public function guide(): JsonResponse
    {
        $data = Cache::remember(CacheKeys::CESSIONS_GUIDE, 300, function () {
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

        return $this->apiSuccess($data);
    }

    /**
     * Page Inertia du Dashboard Module Cessions.
     *
     * GET /module-cessions
     */
    public function page(Request $request, CessionsRepository $repository): Response
    {
        $year = in_array((int) $request->get('year', 0), CessionsRepository::selectableYears(), true)
            ? (int) $request->get('year', 0) : 0;

        return Inertia::render('ModuleCessions/Dashboard', [
            'vue_ensemble' => $this->buildVueEnsembleData($year),
            // OPT-C2 : computeStats déplacé vers CessionsRepository::getSyntheseStats (clé inchangée).
            'synthese'     => $repository->getSyntheseStats($year),
            'year'         => $year,
        ]);
    }

    /**
     * Vue d'ensemble cross-module — KPIs Module Reprise + Module Cessions + intersection.
     * Cache 10 minutes.
     *
     * GET /api/module-cessions/vue-ensemble?year=2025
     */
    public function vueEnsemble(Request $request): JsonResponse
    {
        $year = in_array((int) $request->get('year', 0), CessionsRepository::selectableYears(), true)
            ? (int) $request->get('year', 0) : 0;
        return $this->apiSuccess($this->buildVueEnsembleData($year));
    }

    private function buildVueEnsembleData(int $year = 0): array
    {
        return Cache::remember(CacheKeys::cessionsVueEnsemble($year), 600, function () use ($year) {
            $sevenDaysAgo = now()->subDays(7)->toDateTimeString();
            $allYears     = $year === 0;

            // 1. Companies : agrégation conditionnelle (inchangée, scope global)
            $c = DB::selectOne("
                SELECT
                    SUM(deleted_at IS NULL)                                              AS total,
                    SUM(deleted_at IS NULL AND is_target = 1)                            AS targets,
                    SUM(deleted_at IS NULL AND inpi_enriched_at IS NOT NULL)             AS inpi_enriched,
                    SUM(deleted_at IS NULL AND is_target = 1 AND created_at >= ?)        AS nouvelles_opp_7j
                FROM companies
            ", [$sevenDaysAgo]);

            // 2. Opportunity scores (inchangé, scope global)
            $s = DB::selectOne("
                SELECT
                    COUNT(*)                     AS total,
                    ROUND(AVG(score), 1)         AS avg_score,
                    SUM(level = 'excellent')     AS excellent,
                    SUM(level = 'good')          AS good,
                    SUM(level = 'medium')        AS medium,
                    SUM(level = 'low')           AS low
                FROM opportunity_scores
            ");

            $valorisees = DB::table('company_valuations')->count();

            // 3a. BodaccScan counts
            if (!$allYears) {
                // Index-optimisé : WHERE scan_year=? AND type_annonce=? → index ref (~10ms/type)
                $bRows = DB::select("
                    SELECT 'cession_fonds'  AS t, COUNT(*) AS cnt, NULL AS cession_type_filter FROM bodacc_scan WHERE scan_year = ? AND type_annonce = 'cession_fonds'
                    UNION ALL SELECT 'judiciaire',   COUNT(*), NULL FROM bodacc_scan WHERE scan_year = ? AND type_annonce = 'cession_fonds' AND cession_type = 'judiciaire'
                    UNION ALL SELECT 'amiable',      COUNT(*), NULL FROM bodacc_scan WHERE scan_year = ? AND type_annonce = 'cession_fonds' AND cession_type = 'amiable'
                    UNION ALL SELECT 'modification', COUNT(*), NULL FROM bodacc_scan WHERE scan_year = ? AND type_annonce = 'modification'
                    UNION ALL SELECT 'radiation',    COUNT(*), NULL FROM bodacc_scan WHERE scan_year = ? AND type_annonce = 'radiation'
                ", [$year, $year, $year, $year, $year]);
                $bCounts     = collect($bRows)->pluck('cnt', 't')->map(fn ($v) => (int) $v)->all();
                $derniereMAJ = DB::selectOne("SELECT MAX(date_publication) AS m FROM bodacc_scan WHERE scan_year = ?", [$year])->m;
                $bRecent     = DB::selectOne("
                    SELECT COUNT(*) AS nouvelles_cessions_7j FROM bodacc_scan
                    WHERE scan_year = ? AND type_annonce = 'cession_fonds' AND created_at >= ?
                ", [$year, $sevenDaysAgo]);
            } else {
                // Toutes les années — une seule passe agrégée (full scan, mis en cache)
                $row = DB::selectOne("
                    SELECT
                        SUM(type_annonce = 'cession_fonds')                                  AS cession_fonds,
                        SUM(type_annonce = 'cession_fonds' AND cession_type = 'judiciaire') AS judiciaire,
                        SUM(type_annonce = 'cession_fonds' AND cession_type = 'amiable')    AS amiable,
                        SUM(type_annonce = 'modification')                                   AS modification,
                        SUM(type_annonce = 'radiation')                                      AS radiation
                    FROM bodacc_scan
                ");
                $bCounts = [
                    'cession_fonds' => (int) ($row->cession_fonds ?? 0),
                    'judiciaire'    => (int) ($row->judiciaire    ?? 0),
                    'amiable'       => (int) ($row->amiable       ?? 0),
                    'modification'  => (int) ($row->modification  ?? 0),
                    'radiation'     => (int) ($row->radiation     ?? 0),
                ];
                $derniereMAJ = DB::selectOne("SELECT MAX(date_publication) AS m FROM bodacc_scan")->m;
                $bRecent     = DB::selectOne("
                    SELECT COUNT(*) AS nouvelles_cessions_7j FROM bodacc_scan
                    WHERE type_annonce = 'cession_fonds' AND created_at >= ?
                ", [$sevenDaysAgo]);
            }

            $cessionsTotal = $bCounts['cession_fonds'] ?? 0;

            // 4. Intersection
            $intersectionQuery = DB::table('bodacc_scan as bs')
                ->join('companies as c', 'c.siren', '=', 'bs.siren')
                ->where('bs.type_annonce', 'cession_fonds')
                ->where('c.is_target', true)
                ->whereNull('c.deleted_at');
            if (!$allYears) {
                $intersectionQuery->where('bs.scan_year', $year);
            }
            $intersectionCount = $allYears
                ? $intersectionQuery->distinct()->count('c.id')
                : $intersectionQuery->count();

            // 5. Scan history & status
            $lastScanDate = ScanHistory::latest()->value('created_at');
            $statusQuery  = BodaccScanJob::orderByDesc('scan_year')->orderBy('type_annonce');
            if (!$allYears) {
                $statusQuery->where('scan_year', $year);
            }
            $scanStatus = $statusQuery->get(['type_annonce', 'status', 'scan_year', 'total_records_found', 'completed_at']);

            return [
                'module_reprise' => [
                    'total_companies' => (int) ($c->total       ?? 0),
                    'is_target'       => (int) ($c->targets     ?? 0),
                    'scored'          => (int) ($s->total       ?? 0),
                    'valorisees'      => $valorisees,
                    'score_moyen'     => (float) ($s->avg_score ?? 0),
                    'excellent'       => (int) ($s->excellent   ?? 0),
                    'good'            => (int) ($s->good        ?? 0),
                    'medium'          => (int) ($s->medium      ?? 0),
                    'low'             => (int) ($s->low         ?? 0),
                    'last_scan_date'  => $lastScanDate ? (string) $lastScanDate : null,
                    'inpi_enriched'   => (int) ($c->inpi_enriched ?? 0),
                ],
                'module_cessions' => [
                    'year'                 => $year,
                    'cessions_total'       => $cessionsTotal,
                    'cessions_judiciaires' => $bCounts['judiciaire']   ?? 0,
                    'cessions_amiables'    => $bCounts['amiable']      ?? 0,
                    'modifications'        => $bCounts['modification'] ?? 0,
                    'radiations'           => $bCounts['radiation']    ?? 0,
                ],
                'intersection' => [
                    'count'        => $intersectionCount,
                    'pct_cessions' => $cessionsTotal > 0
                        ? round($intersectionCount / $cessionsTotal * 100, 1)
                        : 0,
                ],
                'signaux_recents' => [
                    'nouvelles_opportunites_7j' => (int) ($c->nouvelles_opp_7j            ?? 0),
                    'nouvelles_cessions_7j'     => (int) ($bRecent->nouvelles_cessions_7j ?? 0),
                    'derniere_maj_bodacc'        => $derniereMAJ
                        ? date('Y-m-d', strtotime((string) $derniereMAJ))
                        : null,
                ],
                'scan_status' => $scanStatus,
            ];
        });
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

        return $this->apiSuccess(['data' => $jobs]);
    }
}
