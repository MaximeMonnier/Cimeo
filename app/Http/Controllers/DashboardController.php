<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Favorite;
use App\Models\OpportunityScore;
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
            // Stats globales
            $totalScored = Company::whereHas('opportunityScore')->count();
            $totalValuations = Company::whereHas('valuation')->count();

            $scoreStats = OpportunityScore::selectRaw('
                AVG(score) as avg_score,
                SUM(CASE WHEN level = "excellent" THEN 1 ELSE 0 END) as excellent_count,
                SUM(CASE WHEN level = "good" THEN 1 ELSE 0 END) as good_count
            ')->first();

            $recentScans = Company::selectRaw('
                DATE(last_synced_at) as created_at,
                COUNT(*) as companies_synchronized,
                COUNT(*) as total_siren_detected
            ')
            ->whereNotNull('last_synced_at')
            ->groupBy(DB::raw('DATE(last_synced_at)'))
            ->orderBy('created_at', 'desc')
            ->take(5)
            ->get()
            ->map(function ($scan, $index) {
                return [
                    'id' => $index + 1,
                    'created_at' => $scan->created_at,
                    'total_siren_detected' => $scan->total_siren_detected,
                    'companies_synchronized' => $scan->companies_synchronized,
                ];
            });

            return [
                'total_companies' => Company::count(),
                'total_targets' => Company::where('is_target', true)->count(),
                'total_scored' => $totalScored,
                'total_valuations' => $totalValuations,
                'avg_score' => $scoreStats->avg_score ?? 0,
                'excellent_count' => $scoreStats->excellent_count ?? 0,
                'good_count' => $scoreStats->good_count ?? 0,
                'liquidations' => Company::where('health_status', 'liquidation')->count(),
                'recent_scans' => $recentScans,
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
