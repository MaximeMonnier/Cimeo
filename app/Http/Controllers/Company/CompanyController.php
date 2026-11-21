<?php

namespace App\Http\Controllers\Company;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Identite\Portes\EntrepriseDuSiren;
use App\Http\Controllers\Controller;
use App\Models\Favorite;
use App\Repository\CompanyRepository;
use App\Repository\VendeurRepository;
use App\Support\CacheKeys;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class CompanyController extends Controller
{
    public function __construct(
        protected CompanyRepository $repository,
        protected VendeurRepository $vendeurRepository,
    ) {}

    public function index(Request $request)
    {
        $filters = [
            'search' => trim($request->query('search', '')),
            'health_status' => $request->query('health_status'),
            'is_target' => $request->query('is_target'),
            'naf_search' => trim($request->query('naf_search', '')),
            'departments' => $request->query('departments', []),
            'effectifs_min' => $request->query('effectifs_min'),
            'effectifs_max' => $request->query('effectifs_max'),
        ];

        $perPage = max(1, min($request->integer('per_page', 20), 100));

        $companies = $this->repository->getPaginatedCompanies(
            $filters,
            $request->query('sort_by', 'name'),
            $request->query('sort_order', 'asc'),
            $perPage,
        );

        // Exception intentionnelle — paginator brut requis par usePaginatedFetch (même raison
        // que OpportunitiesController::list()).
        return response()->json($companies);
    }

    public function showEntreprises()
    {
        $sectors = $this->repository->getDistinctSectors();
        $departments = $this->repository->getDistinctDepartments(false);
        $stats = Cache::remember(CacheKeys::OPPORTUNITIES_STATS, CacheKeys::TTL_SHORT, fn () => $this->repository->getOpportunitiesStats()
        );

        return Inertia::render('Entreprises', [
            'sectors' => $sectors,
            'departments' => $departments,
            'stats' => $stats,
            'initial_mode' => 'opportunities',
        ]);
    }

    public function show(string $siren, EntrepriseDuSiren $entrepriseDuSiren)
    {
        // Une entreprise absente (acquéreur ou vendeur potentiel du Module Cessions) est lue à
        // l'INSEE et créée par la porte du domaine de l'identité (ADR-013).
        try {
            $company = $entrepriseDuSiren->obtenir($siren);
        } catch (EchecAppelExterne $echec) {
            Log::error('Fiche entreprise : l\'INSEE ne répond pas', [
                'siren' => $siren,
                'statut' => $echec->statut,
                'motif' => $echec->motif,
            ]);

            abort(503);
        }

        if ($company === null) {
            abort(404);
        }

        $company->load([
            'bodaccAnnouncements' => fn ($q) => $q->where('is_collective_procedure', true)->orderBy('date', 'desc'),
            'opportunityScore',
        ]);

        $sessionId = request()->cookie('ma_visitor_id');
        $isFavorite = $sessionId
            ? Favorite::where('company_id', $company->id)->where('session_id', $sessionId)->exists()
            : false;

        // Plan de cession judiciaire ouvert (vente active) — set partagé déjà caché (lookup O(1)).
        $planSet = array_flip($this->vendeurRepository->getPlanCessionSirens());
        $company->has_plan_cession = isset($planSet[$company->siren]);

        return Inertia::render('EntrepriseDetails', [
            'company' => $company,
            'isFavorite' => $isFavorite,
        ]);
    }
}
