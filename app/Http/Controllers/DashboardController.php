<?php

namespace App\Http\Controllers;

use App\Models\Favorite;
use App\Repository\CompanyRepository;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        protected CompanyRepository $repository
    ) {}

    public function index(): Response
    {
        // Agrégats cachés et réchauffés hors requête HTTP (OPT-R1 — voir OPTIMISATION.md §16).
        $stats            = $this->repository->getDashboardStats();
        $topOpportunities = $this->repository->getDashboardTopOpportunities();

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
