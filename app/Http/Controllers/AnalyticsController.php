<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Favorite;
use App\Models\OpportunityScore;
use App\Models\BodaccAnnouncement;
use App\Repository\CompanyRepository;
use App\Support\CacheKeys;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Carbon\Carbon;

class AnalyticsController extends Controller
{
    public function __construct(
        protected CompanyRepository $repository,
    ) {}

    /**
     * Affiche le dashboard analytics avec les statistiques de scoring
     */
    public function index(): Response
    {
        $data = Cache::remember(CacheKeys::ANALYTICS_INDEX, CacheKeys::TTL_MEDIUM, function () {
            // ──────────────────────────────────────────────────────────────
            // NOTE : topOpportunities est mis en cache séparément et enrichi
            // avec is_favorite HORS du cache (donnée per-user).
            // ──────────────────────────────────────────────────────────────
            $scoreDistribution = OpportunityScore::query()
                ->select('level', DB::raw('count(*) as count'))
                ->groupBy('level')
                ->get()
                ->mapWithKeys(fn($item) => [$item->level => $item->count]);

            $rawRanges = DB::table('opportunity_scores')
                ->selectRaw("
                    SUM(CASE WHEN score BETWEEN 90 AND 100 THEN 1 ELSE 0 END) as `90-100`,
                    SUM(CASE WHEN score BETWEEN 80 AND 89  THEN 1 ELSE 0 END) as `80-89`,
                    SUM(CASE WHEN score BETWEEN 70 AND 79  THEN 1 ELSE 0 END) as `70-79`,
                    SUM(CASE WHEN score BETWEEN 60 AND 69  THEN 1 ELSE 0 END) as `60-69`,
                    SUM(CASE WHEN score BETWEEN 50 AND 59  THEN 1 ELSE 0 END) as `50-59`,
                    SUM(CASE WHEN score BETWEEN 40 AND 49  THEN 1 ELSE 0 END) as `40-49`,
                    SUM(CASE WHEN score < 40              THEN 1 ELSE 0 END) as `0-39`
                ")
                ->first();

            $scoreRanges = [
                '90-100' => (int) $rawRanges->{'90-100'},
                '80-89'  => (int) $rawRanges->{'80-89'},
                '70-79'  => (int) $rawRanges->{'70-79'},
                '60-69'  => (int) $rawRanges->{'60-69'},
                '50-59'  => (int) $rawRanges->{'50-59'},
                '40-49'  => (int) $rawRanges->{'40-49'},
                '0-39'   => (int) $rawRanges->{'0-39'},
            ];

            $topOpportunities = [];  // injecté hors cache ci-dessous

            $confidenceDistribution = OpportunityScore::query()
                ->select('confidence', DB::raw('count(*) as count'))
                ->groupBy('confidence')
                ->get()
                ->mapWithKeys(fn($item) => [$item->confidence => $item->count]);

            $topSectors = DB::table('companies')
                ->join('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
                ->whereNull('companies.deleted_at')
                ->where('opportunity_scores.score', '>=', 60)
                ->whereNotNull('companies.naf_code')
                ->selectRaw('SUBSTRING(companies.naf_code, 1, 2) as sector, COUNT(*) as count, ROUND(AVG(opportunity_scores.score)) as avg_score')
                ->groupBy('sector')
                ->orderByDesc('count')
                ->limit(10)
                ->get()
                ->mapWithKeys(fn($item) => [$item->sector => [
                    'count'     => $item->count,
                    'avg_score' => $item->avg_score,
                    'label'     => config("naf.divisions.{$item->sector}", "NAF {$item->sector}"),
                ]]);

            $topRegions = DB::table('companies')
                ->join('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
                ->whereNull('companies.deleted_at')
                ->where('opportunity_scores.score', '>=', 60)
                ->whereNotNull('companies.postal_code')
                ->selectRaw('SUBSTRING(companies.postal_code, 1, 2) as department, COUNT(*) as count, ROUND(AVG(opportunity_scores.score)) as avg_score')
                ->groupBy('department')
                ->orderByDesc('count')
                ->limit(10)
                ->get()
                ->mapWithKeys(fn($item) => [$item->department => [
                    'count'      => $item->count,
                    'avg_score'  => $item->avg_score,
                    'department' => $item->department,
                ]]);

            $geographicData = DB::table('companies')
                ->join('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
                ->whereNull('companies.deleted_at')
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
                    'count'      => $item->count,
                    'excellent'  => $item->excellent,
                    'good'       => $item->good,
                    'avg_score'  => $item->avg_score,
                ])
                ->values();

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

            $stats = [
                'total_companies'       => Company::where('is_target', true)->count(),
                'total_scored'          => OpportunityScore::count(),
                'excellent_count'       => $scoreDistribution['excellent'] ?? 0,
                'good_count'            => $scoreDistribution['good'] ?? 0,
                'medium_count'          => $scoreDistribution['medium'] ?? 0,
                'low_count'             => $scoreDistribution['low'] ?? 0,
                'avg_score'             => round(OpportunityScore::avg('score'), 1),
                'high_confidence_count' => $confidenceDistribution['high'] ?? 0,
            ];

            return [
                'stats'                  => $stats,
                'scoreDistribution'      => $scoreDistribution,
                'scoreRanges'            => $scoreRanges,
                'topOpportunities'       => $topOpportunities,
                'confidenceDistribution' => $confidenceDistribution,
                'topSectors'             => $topSectors,
                'topRegions'             => $topRegions,
                'geographicData'         => $geographicData,
                'timelineData'           => $timelineData,
            ];
        });

        // Top 10 mis en cache séparément (sans is_favorite, donnée globale) — v2: plain array
        $topOpportunities = Cache::remember(CacheKeys::ANALYTICS_TOP_OPPORTUNITIES, CacheKeys::TTL_MEDIUM, function () {
            return $this->repository->getTopOpportunities(10)
                ->map(fn($company) => [
                    'id'               => $company->id,
                    'siren'            => $company->siren,
                    'name'             => $company->name,
                    'city'             => $company->city,
                    'score'            => $company->opportunityScore->score,
                    'level'            => $company->opportunityScore->level,
                    'level_label'      => $company->opportunityScore->level_label,
                    'confidence'       => $company->opportunityScore->confidence,
                    'confidence_label' => $company->opportunityScore->confidence_label,
                    'naf_code'         => $company->naf_code,
                    'ape_label'        => $company->ape_label,
                    'effectifs'        => $company->effectifs,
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

        $data['topOpportunities'] = $topOpportunities;

        return Inertia::render('Analytics', $data);
    }

    /**
     * API : entreprises géocodées d'un ou plusieurs départements pour la carte interactive.
     * GET /api/analytics/companies-map?departments[]=75&departments[]=92
     *
     * Retourne uniquement les entreprises avec latitude/longitude renseignés.
     */
    public function companiesMap(Request $request): JsonResponse
    {
        $departments = array_slice($request->input('departments', []), 0, 10);

        if (empty($departments)) {
            return response()->json([]);
        }

        $cacheKey = 'analytics.companies_map.' . md5(implode(',', $departments));

        $companies = Cache::remember($cacheKey, 3600, function () use ($departments) {
            return Company::query()
                ->whereHas('opportunityScore')
                ->with('opportunityScore:id,company_id,score,level')
                ->whereNotNull('latitude')
                ->whereNotNull('longitude')
                ->where(function ($q) use ($departments) {
                    foreach ($departments as $dept) {
                        $q->orWhere('postal_code', 'LIKE', substr((string) $dept, 0, 2) . '%');
                    }
                })
                ->select('id', 'siren', 'name', 'city', 'postal_code', 'health_status', 'effectifs', 'latitude', 'longitude')
                ->limit(300)
                ->get()
                ->map(fn($c) => [
                    'siren'         => $c->siren,
                    'name'          => $c->name,
                    'city'          => $c->city,
                    'health_status' => $c->health_status,
                    'effectifs'     => $c->effectifs,
                    'score'         => $c->opportunityScore?->score,
                    'level'         => $c->opportunityScore?->level,
                    'latitude'      => (float) $c->latitude,
                    'longitude'     => (float) $c->longitude,
                ])
                ->values()
                ->all();
        });

        return response()->json($companies);
    }
}
