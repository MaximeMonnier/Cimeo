<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\OpportunityScore;
use App\Repository\CompanyRepository;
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
        $stats = Cache::remember('dashboard.stats', 1800, function () {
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

        // Top 10 opportunités par score
        $topOpportunities = Cache::remember('dashboard.top_opportunities', 1800, function () {
            return $this->repository->getTopOpportunities(10);
        });

        return Inertia::render('Dashboard', [
            'stats' => $stats,
            'topOpportunities' => $topOpportunities,
        ]);
    }
}
