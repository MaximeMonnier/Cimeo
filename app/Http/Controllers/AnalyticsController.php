<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ApiResponds;
use App\Models\Favorite;
use App\Repository\AnalyticsRepository;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class AnalyticsController extends Controller
{
    use ApiResponds;
    public function __construct(
        protected AnalyticsRepository $analyticsRepository,
    ) {}

    /**
     * Affiche le dashboard analytics avec les statistiques de scoring
     */
    public function index(Request $request): Response
    {
        $timelineMonths = (int) $request->input('timeline_months', 6);
        $timelineMonths = in_array($timelineMonths, [6, 12, 24], true) ? $timelineMonths : 6;

        // Bloc agrégé + cache déplacés dans le repository (PATTERNS.md §1/§6, OPT-R2).
        // Réchauffés hors requête HTTP par `analytics:warm` (cron 30 min) → cold path jamais subi.
        $data = $this->analyticsRepository->getAnalyticsIndexData();

        // timelineData — caché par valeur de timeline_months (paramètre dynamique : 6/12/24),
        // les 3 vues sont préchauffées par `analytics:warm`.
        $data['timelineData']    = $this->analyticsRepository->getTimelineData($timelineMonths);
        $data['timeline_months'] = $timelineMonths;

        // Top 10 caché séparément (sans is_favorite, donnée globale) — v2: plain array
        $topOpportunities = $this->analyticsRepository->getTopOpportunitiesData();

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
        $bounds = \App\Support\MapBounds::fromRequest($request);
        $departments = (array) $request->input('departments', []);
        if ($bounds === null) {
            $departments = array_slice($departments, 0, 10);
        }

        if (empty($departments)) {
            return $this->apiSuccess(['data' => []]);
        }

        // Opt-in : la carte d'accueil (couche Reprises exhaustive) demande TOUTES les reprises
        // géocodées (is_target, scorées ou non) ; la page Analytics garde le défaut (scorées seules).
        $includeUnscored = $request->boolean('include_unscored');

        // Vue par viewport : données dépendantes du cadre courant → non cachées (clés infinies).
        if ($bounds !== null) {
            return $this->apiSuccess([
                'data' => $this->analyticsRepository->getCompaniesMap($departments, $includeUnscored, $bounds),
            ]);
        }

        // v2 (août 2026) : le payload porte désormais `postal_code` (repli de localisation carte)
        // → bump obligatoire, sinon les entrées v1 sans ce champ survivent jusqu'au TTL (1 h).
        $cacheKey = 'analytics.companies_map.v2.'
            . ($includeUnscored ? 'all.' : '')
            . md5(implode(',', $departments));

        $companies = Cache::remember($cacheKey, 3600, function () use ($departments, $includeUnscored) {
            return $this->analyticsRepository->getCompaniesMap($departments, $includeUnscored);
        });

        return $this->apiSuccess(['data' => $companies]);
    }
}
