<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\OpportunityScore;
use App\Models\BodaccAnnouncement;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Carbon\Carbon;

class AnalyticsController extends Controller
{
    /**
     * Affiche le dashboard analytics avec les statistiques de scoring
     */
    public function index(): Response
    {
        $data = Cache::remember('analytics.index', 3600, function () {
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

            // Top secteurs (NAF code 2 premiers chiffres) — SQL natif, GROUP BY en base
            $topSectors = DB::table('companies')
                ->join('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
                ->where('opportunity_scores.score', '>=', 60)
                ->whereNotNull('companies.naf_code')
                ->selectRaw('SUBSTRING(companies.naf_code, 1, 2) as sector, COUNT(*) as count, ROUND(AVG(opportunity_scores.score)) as avg_score')
                ->groupBy('sector')
                ->orderByDesc('count')
                ->limit(10)
                ->get()
                ->mapWithKeys(fn($item) => [$item->sector => [
                    'count' => $item->count,
                    'avg_score' => $item->avg_score,
                ]]);

            // Top régions (par département via code postal) — SQL natif, GROUP BY en base
            $topRegions = DB::table('companies')
                ->join('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
                ->where('opportunity_scores.score', '>=', 60)
                ->whereNotNull('companies.postal_code')
                ->selectRaw('SUBSTRING(companies.postal_code, 1, 2) as department, COUNT(*) as count, ROUND(AVG(opportunity_scores.score)) as avg_score')
                ->groupBy('department')
                ->orderByDesc('count')
                ->limit(10)
                ->get()
                ->mapWithKeys(fn($item) => [$item->department => [
                    'count' => $item->count,
                    'avg_score' => $item->avg_score,
                    'department' => $item->department,
                ]]);

            // Données géographiques détaillées pour la carte — SQL natif, GROUP BY en base
            $geographicData = DB::table('companies')
                ->join('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
                ->whereNotNull('companies.postal_code')
                ->selectRaw('
                    SUBSTRING(companies.postal_code, 1, 2) as department,
                    COUNT(*) as count,
                    SUM(CASE WHEN opportunity_scores.level = "excellent" THEN 1 ELSE 0 END) as excellent,
                    SUM(CASE WHEN opportunity_scores.level = "good" THEN 1 ELSE 0 END) as good,
                    ROUND(AVG(opportunity_scores.score), 1) as avg_score
                ')
                ->groupBy('department')
                ->get()
                ->map(fn($item) => [
                    'department' => $item->department,
                    'count' => $item->count,
                    'excellent' => $item->excellent,
                    'good' => $item->good,
                    'avg_score' => $item->avg_score,
                ])
                ->values();

            // Évolution temporelle des annonces BODACC (6 derniers mois)
            $timelineData = BodaccAnnouncement::query()
                ->where('date', '>=', Carbon::now()->subMonths(6))
                ->whereNotNull('date')
                ->select(
                    DB::raw('DATE_FORMAT(date, "%Y-%m") as month'),
                    DB::raw('count(*) as count')
                )
                ->groupBy('month')
                ->orderBy('month')
                ->get()
                ->map(fn($item) => [
                    'month' => Carbon::createFromFormat('Y-m', $item->month)->format('M Y'),
                    'count' => $item->count,
                ]);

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

            return [
                'stats' => $stats,
                'scoreDistribution' => $scoreDistribution,
                'scoreRanges' => $scoreRanges,
                'topOpportunities' => $topOpportunities,
                'confidenceDistribution' => $confidenceDistribution,
                'topSectors' => $topSectors,
                'topRegions' => $topRegions,
                'geographicData' => $geographicData,
                'timelineData' => $timelineData,
            ];
        });

        return Inertia::render('Analytics', $data);
    }
}
