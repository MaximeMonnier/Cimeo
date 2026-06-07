<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use App\Jobs\SyncCompanyJob;
use App\Models\Company;
use App\Models\Favorite;
use App\Repository\CompanyRepository;
use App\Repository\VendeurRepository;
use App\Services\Company\CompanyAggregator;
use App\Services\Company\CompanySynchronizer;
use App\Support\CacheKeys;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Exceptions\Request\RequestException;

class CompanyController extends Controller
{
    use ApiResponds;
    public function __construct(
        protected CompanyRepository $repository,
        protected VendeurRepository $vendeurRepository,
    ) {
    }

    public function index(Request $request)
    {
        $filters = [
            'search'        => trim($request->query('search', '')),
            'health_status' => $request->query('health_status'),
            'is_target'     => $request->query('is_target'),
            'naf_search'    => trim($request->query('naf_search', '')),
            'departments'   => $request->query('departments', []),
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
        // que OpportunitiesController::list()). Voir PATTERNS.md section 4.
        return response()->json($companies);
    }

    public function showEntreprises()
    {
        $sectors     = $this->repository->getDistinctSectors();
        $departments = $this->repository->getDistinctDepartments(false);
        $stats       = Cache::remember(CacheKeys::OPPORTUNITIES_STATS, CacheKeys::TTL_SHORT, fn() =>
            $this->repository->getOpportunitiesStats()
        );

        return Inertia::render('Entreprises', [
            'sectors'      => $sectors,
            'departments'  => $departments,
            'stats'        => $stats,
            'initial_mode' => 'opportunities',
        ]);
    }
    public function show(string $siren)
    {
        if (! preg_match('/^\d{9}$/', $siren)) {
            abort(404);
        }

        $company = Company::where('siren', $siren)
            ->with([
                'bodaccAnnouncements' => fn($q) => $q->where('is_collective_procedure', true)->orderBy('date', 'desc'),
                'opportunityScore',
            ])
            ->first();

        // Si l'entreprise n'est pas encore en base (ex: acquéreur ou vendeur potentiel du Module Cessions),
        // on la synchronise à la volée via SIRENE — elle sera disponible instantanément aux visites suivantes.
        if (! $company) {
            try {
                $company = app(CompanySynchronizer::class)->sync($siren);
                $company->load([
                    'bodaccAnnouncements' => fn($q) => $q->where('is_collective_procedure', true)->orderBy('date', 'desc'),
                    'opportunityScore',
                ]);
            } catch (RequestException|FatalRequestException $e) {
                if ($e->getResponse()?->status() === 404) {
                    abort(404);
                }

                $this->logSyncFailure($siren, $e, $e->getResponse()?->status());

                abort(500);
            } catch (\Throwable $e) {
                $this->logSyncFailure($siren, $e);

                abort(500);
            }
        }

        $sessionId  = request()->cookie('ma_visitor_id');
        $isFavorite = $sessionId
            ? Favorite::where('company_id', $company->id)->where('session_id', $sessionId)->exists()
            : false;

        // Plan de cession judiciaire ouvert (vente active) — set partagé déjà caché (lookup O(1)).
        $planSet = array_flip($this->vendeurRepository->getPlanCessionSirens());
        $company->has_plan_cession = isset($planSet[$company->siren]);

        return Inertia::render('EntrepriseDetails', [
            'company'    => $company,
            'isFavorite' => $isFavorite,
        ]);
    }

    public function showApi(string $siren)
    {
        $company = app(CompanyAggregator::class)->fetch($siren);

        return $this->apiSuccess(['company' => $company]);
    }

    public function sync(string $siren)
    {
        dispatch(new SyncCompanyJob($siren));
        return $this->apiSuccess([], 'Synchronisation lancée');
    }

    public function search(Request $request)
    {
        $siren = $request->input('siren');

        if (!$siren) {
            return $this->apiError('Le SIREN est requis', 400);
        }

        // Validation du format SIREN (9 chiffres)
        if (!preg_match('/^\d{9}$/', $siren)) {
            return $this->apiError('Le SIREN doit contenir exactement 9 chiffres', 400);
        }

        try {
            // Synchronisation via le CompanySynchronizer
            $synchronizer = app(CompanySynchronizer::class);
            $company = $synchronizer->sync($siren);

            // Charger uniquement les annonces de procédures collectives
            $company->load(['bodaccAnnouncements' => fn($q) => $q->where('is_collective_procedure', true)->orderBy('date', 'desc')]);

            return $this->apiSuccess(['data' => $company]);
        } catch (\Exception $e) {
            \Log::error('Erreur lors de la recherche d\'entreprise', [
                'siren' => $siren,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return $this->apiError('Entreprise non trouvée ou erreur lors de la récupération des données', 404);
        }
    }

    private function logSyncFailure(string $siren, \Throwable $e, ?int $status = null): void
    {
        Log::error('Impossible de synchroniser l\'entreprise à la volée', [
            'siren' => $siren,
            'exception' => $e::class,
            'message' => $e->getMessage(),
            'status' => $status,
        ]);
    }

}
