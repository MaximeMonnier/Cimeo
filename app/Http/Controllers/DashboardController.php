<?php

namespace App\Http\Controllers;

use App\Models\Favorite;
use App\Models\ScanHistory;
use App\Repository\CompanyRepository;
use App\Support\CacheKeys;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        protected CompanyRepository $repository
    ) {}

    public function index(): Response
    {
        $stats = Cache::remember(CacheKeys::DASHBOARD_STATS, CacheKeys::TTL_SHORT, function () {
            // Agrégation companies + relations en une seule passe — Pattern 6
            $row = DB::selectOne("
                SELECT
                    SUM(c.deleted_at IS NULL AND c.source = 'bodacc')                      AS total_companies,
                    SUM(c.deleted_at IS NULL AND c.is_target = 1)                    AS total_targets,
                    SUM(c.deleted_at IS NULL AND c.health_status = 'liquidation')    AS liquidations,
                    SUM(c.deleted_at IS NULL AND os.company_id IS NOT NULL)          AS total_scored,
                    SUM(c.deleted_at IS NULL AND cv.company_id IS NOT NULL)          AS total_valuations
                FROM companies c
                LEFT JOIN (SELECT DISTINCT company_id FROM opportunity_scores) os ON os.company_id = c.id
                LEFT JOIN (SELECT DISTINCT company_id FROM company_valuations)  cv ON cv.company_id = c.id
            ");

            // Stats de score — table légère, passe séparée
            $scoreRow = DB::selectOne("
                SELECT
                    AVG(os.score)               AS avg_score,
                    SUM(os.level = 'excellent') AS excellent_count,
                    SUM(os.level = 'good')      AS good_count
                FROM opportunity_scores os
                INNER JOIN companies c ON c.id = os.company_id
                WHERE c.deleted_at IS NULL
            ");

            $recentScans = ScanHistory::latest('started_at')
                ->take(5)
                ->get(['id', 'started_at', 'sirens_detected', 'companies_synced', 'status'])
                ->map(fn ($scan) => [
                    'id'                     => $scan->id,
                    'created_at'             => $scan->started_at,
                    'total_siren_detected'   => $scan->sirens_detected,
                    'companies_synchronized' => $scan->companies_synced,
                    'status'                 => $scan->status,
                ]);

            return [
                'total_companies'  => (int) ($row->total_companies ?? 0),
                'total_targets'    => (int) ($row->total_targets ?? 0),
                'total_scored'     => (int) ($row->total_scored ?? 0),
                'total_valuations' => (int) ($row->total_valuations ?? 0),
                'avg_score'        => $scoreRow->avg_score ?? 0,
                'excellent_count'  => (int) ($scoreRow->excellent_count ?? 0),
                'good_count'       => (int) ($scoreRow->good_count ?? 0),
                'liquidations'     => (int) ($row->liquidations ?? 0),
                'recent_scans'     => $recentScans,
            ];
        });

        // Top 10 opportunités (cache global, sans is_favorite) — v2: plain array
        $topOpportunities = Cache::remember(CacheKeys::DASHBOARD_TOP_OPPORTUNITIES, CacheKeys::TTL_SHORT, function () {
            return $this->repository->getTopOpportunities(10)
                ->map(fn($c) => [
                    'id'               => $c->id,
                    'siren'            => $c->siren,
                    'name'             => $c->name,
                    'city'             => $c->city,
                    'naf_code'         => $c->naf_code,
                    'ape_label'        => $c->ape_label,
                    'effectifs'        => $c->effectifs,
                    'opportunity_score' => $c->opportunityScore ? [
                        'score'       => $c->opportunityScore->score,
                        'level'       => $c->opportunityScore->level,
                        'level_label' => $c->opportunityScore->level_label,
                    ] : null,
                ])
                ->values()
                ->all();
        });

        // Injecter is_favorite par visiteur (hors cache — donnée per-user)
        $sessionId = request()->cookie('ma_visitor_id');
        $favoriteIds = [];
        if ($sessionId) {
            $ids = array_column($topOpportunities, 'id');
            $favoriteIds = Favorite::where('session_id', $sessionId)
                ->whereIn('company_id', $ids)
                ->pluck('company_id')
                ->flip()
                ->all();
        }
        $topOpportunities = array_map(
            fn($co) => array_merge($co, ['is_favorite' => isset($favoriteIds[$co['id']])]),
            $topOpportunities
        );

        return Inertia::render('Dashboard', [
            'stats'            => $stats,
            'topOpportunities' => $topOpportunities,
        ]);
    }
}
