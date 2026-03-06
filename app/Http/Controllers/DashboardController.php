<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\OpportunityScore;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(): Response
    {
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

        $stats = [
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

        // Top 10 opportunités par score
        $topOpportunities = Company::query()
            ->whereHas('opportunityScore')
            ->with('opportunityScore')
            ->join('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
            ->orderByDesc('opportunity_scores.score')
            ->limit(10)
            ->select('companies.*')
            ->get();

        return Inertia::render('Dashboard', [
            'stats' => $stats,
            'topOpportunities' => $topOpportunities,
        ]);
    }
}
