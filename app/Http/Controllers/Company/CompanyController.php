<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use App\Jobs\SyncCompanyJob;
use App\Models\Company;
use App\Models\Favorite;
use App\Repository\CompanyRepository;
use App\Services\Company\CompanyAggregator;
use App\Services\Company\CompanySynchronizer;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CompanyController extends Controller
{
    use ApiResponds;
    public function __construct(
        protected CompanyRepository $repository
    ) {
    }

    public function index(Request $request)
    {
        $rawSearch = trim($request->query('search', ''));
        $search    = $rawSearch ?: null;
        $searchLike = $search ? str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) : null;
        $healthStatus = $request->query('health_status');
        $isTarget = $request->query('is_target');
        $hasAnnouncements = $request->query('has_announcements');

        $query = Company::with(['bodaccAnnouncements' => fn($q) => $q->where('is_collective_procedure', true)->orderBy('date', 'desc')]);

        // Appliquer la recherche si présente
        if ($searchLike) {
            $query->where(function ($q) use ($searchLike) {
                $q->where('name', 'like', "%{$searchLike}%")
                  ->orWhere('siren', 'like', "%{$searchLike}%")
                  ->orWhere('activity', 'like', "%{$searchLike}%")
                  ->orWhere('ape_label', 'like', "%{$searchLike}%")
                  ->orWhere('address', 'like', "%{$searchLike}%")
                  ->orWhere('category', 'like', "%{$searchLike}%");
            });
        }

        // Filtrer par statut de santé
        if ($healthStatus && $healthStatus !== 'all') {
            $query->where('health_status', $healthStatus);
        }

        // Filtrer par cible
        if ($isTarget !== null && $isTarget !== '') {
            $query->where('is_target', $isTarget === 'true' || $isTarget === '1');
        }

        // Filtrer par présence d'annonces
        if ($hasAnnouncements !== null && $hasAnnouncements !== '') {
            if ($hasAnnouncements === 'true' || $hasAnnouncements === '1') {
                $query->has('bodaccAnnouncements');
            } else {
                $query->doesntHave('bodaccAnnouncements');
            }
        }

        $companies = $query->orderBy('created_at', 'desc')
            ->paginate(10);

        // Exception intentionnelle — paginator brut requis par usePaginatedFetch (même raison
        // que OpportunitiesController::list()). Voir PATTERNS.md section 4.
        return response()->json($companies);
    }

    public function showEntreprises()
    {
        $sectors = $this->repository->getDistinctSectors(false);
        $departments = $this->repository->getDistinctDepartments(false);

        return Inertia::render('Entreprises', [
            'sectors' => $sectors,
            'departments' => $departments,
        ]);
    }
    public function show(string $siren)
    {
        $company = Company::where('siren', $siren)
            ->with([
                'bodaccAnnouncements' => fn($q) => $q->where('is_collective_procedure', true)->orderBy('date', 'desc'),
                'opportunityScore',
            ])
            ->firstOrFail();

        $sessionId = request()->cookie('ma_visitor_id');
        $isFavorite = $sessionId
            ? Favorite::where('company_id', $company->id)->where('session_id', $sessionId)->exists()
            : false;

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

}
