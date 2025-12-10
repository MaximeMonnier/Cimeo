<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\OpportunityScore;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AnalyticsController extends Controller
{
    /**
     * Affiche le dashboard analytics avec les statistiques de scoring
     */
    public function index(): Response
    {
        // Distribution des scores par niveau
        $scoreDistribution = OpportunityScore::query()
            ->select('level', DB::raw('count(*) as count'))
            ->groupBy('level')
            ->get()
            ->mapWithKeys(fn($item) => [$item->level => $item->count]);

        // Distribution des scores par tranche
        $scoreRanges = [
            '90-100' => OpportunityScore::whereBetween('score', [90, 100])->count(),
            '80-89' => OpportunityScore::whereBetween('score', [80, 89])->count(),
            '70-79' => OpportunityScore::whereBetween('score', [70, 79])->count(),
            '60-69' => OpportunityScore::whereBetween('score', [60, 69])->count(),
            '50-59' => OpportunityScore::whereBetween('score', [50, 59])->count(),
            '40-49' => OpportunityScore::whereBetween('score', [40, 49])->count(),
            '0-39' => OpportunityScore::where('score', '<', 40)->count(),
        ];

        // Top 10 opportunités
        $topOpportunities = Company::query()
            ->whereHas('opportunityScore')
            ->with('opportunityScore')
            ->join('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
            ->orderByDesc('opportunity_scores.score')
            ->limit(10)
            ->select('companies.*')
            ->get()
            ->map(fn($company) => [
                'id' => $company->id,
                'siren' => $company->siren,
                'name' => $company->name,
                'city' => $company->city,
                'score' => $company->opportunityScore->score,
                'level' => $company->opportunityScore->level,
                'level_label' => $company->opportunityScore->level_label,
                'confidence' => $company->opportunityScore->confidence,
                'confidence_label' => $company->opportunityScore->confidence_label,
                'naf_code' => $company->naf_code,
                'ape_label' => $company->ape_label,
                'effectifs' => $company->effectifs,
            ]);

        // Distribution par confiance
        $confidenceDistribution = OpportunityScore::query()
            ->select('confidence', DB::raw('count(*) as count'))
            ->groupBy('confidence')
            ->get()
            ->mapWithKeys(fn($item) => [$item->confidence => $item->count]);

        // Top secteurs (NAF code 2 premiers chiffres)
        $topSectors = Company::query()
            ->whereHas('opportunityScore', function ($query) {
                $query->where('score', '>=', 60); // Good et Excellent seulement
            })
            ->with('opportunityScore')
            ->get()
            ->groupBy(fn($company) => substr($company->naf_code ?? '00', 0, 2))
            ->map(fn($companies) => [
                'count' => $companies->count(),
                'avg_score' => round($companies->avg(fn($c) => $c->opportunityScore->score)),
            ])
            ->sortByDesc('count')
            ->take(10);

        // Top régions (par département via code postal)
        $topRegions = Company::query()
            ->whereHas('opportunityScore', function ($query) {
                $query->where('score', '>=', 60);
            })
            ->with('opportunityScore')
            ->get()
            ->groupBy(fn($company) => substr($company->postal_code ?? '00000', 0, 2))
            ->map(fn($companies) => [
                'count' => $companies->count(),
                'avg_score' => round($companies->avg(fn($c) => $c->opportunityScore->score)),
                'department' => substr($companies->first()->postal_code ?? '00', 0, 2),
            ])
            ->sortByDesc('count')
            ->take(10);

        // Statistiques générales
        $stats = [
            'total_companies' => Company::where('is_target', true)->count(),
            'total_scored' => OpportunityScore::count(),
            'excellent_count' => $scoreDistribution['excellent'] ?? 0,
            'good_count' => $scoreDistribution['good'] ?? 0,
            'medium_count' => $scoreDistribution['medium'] ?? 0,
            'low_count' => $scoreDistribution['low'] ?? 0,
            'avg_score' => round(OpportunityScore::avg('score'), 1),
            'high_confidence_count' => $confidenceDistribution['high'] ?? 0,
        ];

        return Inertia::render('Analytics', [
            'stats' => $stats,
            'scoreDistribution' => $scoreDistribution,
            'scoreRanges' => $scoreRanges,
            'topOpportunities' => $topOpportunities,
            'confidenceDistribution' => $confidenceDistribution,
            'topSectors' => $topSectors,
            'topRegions' => $topRegions,
        ]);
    }
}
