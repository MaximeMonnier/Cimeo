<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ApiResponds;
use App\Models\Company;
use App\Models\Favorite;
use App\Repository\AnalyticsRepository;
use App\Repository\CompanyRepository;
use App\Support\CacheKeys;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class AnalyticsController extends Controller
{
    use ApiResponds;
    public function __construct(
        protected CompanyRepository $repository,
        protected AnalyticsRepository $analyticsRepository,
    ) {}

    /**
     * Affiche le dashboard analytics avec les statistiques de scoring
     */
    public function index(Request $request): Response
    {
        $timelineMonths = (int) $request->input('timeline_months', 6);
        $timelineMonths = in_array($timelineMonths, [6, 12, 24], true) ? $timelineMonths : 6;

        $data = Cache::remember(CacheKeys::ANALYTICS_INDEX, CacheKeys::TTL_MEDIUM, function () {
            // ──────────────────────────────────────────────────────────────
            // NOTE : topOpportunities est mis en cache séparément et enrichi
            // avec is_favorite HORS du cache (donnée per-user).
            // timelineData est calculé hors cache (dépend de timeline_months).
            // ──────────────────────────────────────────────────────────────
            $scoreDistribution      = $this->analyticsRepository->getScoreDistribution();
            $scoreRanges            = $this->analyticsRepository->getScoreRanges();
            $confidenceDistribution = $this->analyticsRepository->getConfidenceDistribution();
            $topSectors             = $this->analyticsRepository->getTopSectors();
            $topRegions             = $this->analyticsRepository->getTopRegions();
            $geographicData         = $this->analyticsRepository->getGeographicData();
            $topNafCodes            = $this->analyticsRepository->getTopNafCodes(30);

            $stats = [
                'total_companies'       => Company::where('is_target', true)->count(),
                'total_scored'          => \App\Models\OpportunityScore::count(),
                'excellent_count'       => $scoreDistribution['excellent'] ?? 0,
                'good_count'            => $scoreDistribution['good'] ?? 0,
                'medium_count'          => $scoreDistribution['medium'] ?? 0,
                'low_count'             => $scoreDistribution['low'] ?? 0,
                'avg_score'             => round(\App\Models\OpportunityScore::avg('score'), 1),
                'high_confidence_count' => $confidenceDistribution['high'] ?? 0,
            ];

            return [
                'stats'                  => $stats,
                'scoreDistribution'      => $scoreDistribution,
                'scoreRanges'            => $scoreRanges,
                'topOpportunities'       => [],  // injecté hors cache ci-dessous
                'confidenceDistribution' => $confidenceDistribution,
                'topSectors'             => $topSectors,
                'topRegions'             => $topRegions,
                'geographicData'         => $geographicData,
                'topNafCodes'            => $topNafCodes,
            ];
        });

        // timelineData hors cache — dépend de timeline_months (paramètre dynamique)
        $data['timelineData']    = $this->analyticsRepository->getTimelineData($timelineMonths);
        $data['timeline_months'] = $timelineMonths;

        // Top 10 mis en cache séparément (sans is_favorite, donnée globale) — v2: plain array
        $topOpportunities = Cache::remember(CacheKeys::ANALYTICS_TOP_OPPORTUNITIES, CacheKeys::TTL_MEDIUM, function () {
            return $this->repository->getTopOpportunities(10)
                ->map(fn($company) => [
                    'id'               => $company->id,
                    'siren'            => $company->siren,
                    'name'             => $company->name,
                    'city'             => $company->city,
                    'score'            => $company->opportunityScore?->score,
                    'level'            => $company->opportunityScore?->level,
                    'level_label'      => $company->opportunityScore?->level_label,
                    'confidence'       => $company->opportunityScore?->confidence,
                    'confidence_label' => $company->opportunityScore?->confidence_label,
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
            return $this->apiSuccess(['data' => []]);
        }

        $cacheKey = 'analytics.companies_map.' . md5(implode(',', $departments));

        $companies = Cache::remember($cacheKey, 3600, function () use ($departments) {
            return $this->analyticsRepository->getCompaniesMap($departments);
        });

        return $this->apiSuccess(['data' => $companies]);
    }
}
