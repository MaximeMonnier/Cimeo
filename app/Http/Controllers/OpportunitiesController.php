<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Favorite;
use App\Repository\CompanyRepository;
use Illuminate\Database\Eloquent\Builder;
use App\Http\Requests\OpportunityFilterRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class OpportunitiesController extends Controller
{
    public function __construct(
        protected CompanyRepository $repository
    ) {
    }

    /**
     * Affiche la page Opportunités
     */
    public function index(): Response
    {
        $sectors = $this->repository->getDistinctSectors(true);
        $departments = $this->repository->getDistinctDepartments(true);

        return Inertia::render('Opportunites', [
            'sectors' => $sectors,
            'departments' => $departments,
        ]);
    }

    /**
     * API pour récupérer les opportunités avec filtres
     */
    public function list(OpportunityFilterRequest $request)
    {
        $query = Company::query()
            ->whereHas('opportunityScore')
            ->with(['opportunityScore', 'valuation']);

        $query = $this->applyFilters($query, $request);

        // Tri
        $sortBy = $request->get('sort_by', 'score');
        $sortOrder = $request->get('sort_order', 'desc');

        if ($sortBy === 'score') {
            $query->join('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
                  ->orderBy('opportunity_scores.score', $sortOrder)
                  ->select('companies.*');
        } elseif ($sortBy === 'valuation') {
            $query->leftJoin('company_valuations', 'companies.id', '=', 'company_valuations.company_id')
                  ->orderBy('company_valuations.valuation_median', $sortOrder)
                  ->select('companies.*');
        } elseif ($sortBy === 'name') {
            $query->orderBy('name', $sortOrder);
        } elseif ($sortBy === 'effectifs') {
            $query->orderBy('effectifs', $sortOrder);
        } elseif ($sortBy === 'city') {
            $query->orderBy('city', $sortOrder);
        }

        // Vérifier si les entreprises sont en favoris
        $sessionId = $this->getVisitorId();
        $companies = $query->paginate($request->get('per_page', 20));

        // Ajouter le flag is_favorite
        $favoriteCompanyIds = Favorite::where('session_id', $sessionId)
            ->pluck('company_id')
            ->toArray();

        $companies->getCollection()->transform(function($company) use ($favoriteCompanyIds) {
            $company->is_favorite = in_array($company->id, $favoriteCompanyIds);
            return $company;
        });

        return response()->json($companies);
    }

    /**
     * Ajouter ou retirer une entreprise des favoris
     */
    public function toggleFavorite(Request $request, $companyId)
    {
        $sessionId = $this->getVisitorId();

        $favorite = Favorite::where('company_id', $companyId)
            ->where('session_id', $sessionId)
            ->first();

        if ($favorite) {
            $favorite->delete();
            return response()->json([
                'success' => true,
                'is_favorite' => false,
                'message' => 'Retiré des favoris'
            ]);
        } else {
            Favorite::create([
                'company_id' => $companyId,
                'session_id' => $sessionId,
                'notes' => $request->input('notes'),
            ]);

            return response()->json([
                'success' => true,
                'is_favorite' => true,
                'message' => 'Ajouté aux favoris'
            ]);
        }
    }

    /**
     * Export CSV des opportunités
     */
    public function exportCsv(OpportunityFilterRequest $request)
    {
        $query = Company::query()
            ->whereHas('opportunityScore')
            ->with(['opportunityScore', 'valuation']);

        $query = $this->applyFilters($query, $request);

        $filename = 'opportunites_' . date('Y-m-d_His') . '.csv';
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function() use ($query) {
            $file = fopen('php://output', 'w');

            // BOM UTF-8 pour Excel
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));

            // En-têtes
            fputcsv($file, [
                'SIREN',
                'Nom',
                'Ville',
                'Code Postal',
                'Secteur (NAF)',
                'Activité',
                'Effectifs',
                'Score',
                'Niveau',
                'Confiance',
                'Statut Santé',
                'Date Création',
                'Valorisation Min (€)',
                'Valorisation Médiane (€)',
                'Valorisation Max (€)',
                'Confiance Valorisation',
            ], ';');

            // Données par blocs de 500 pour éviter les pics mémoire
            $query->chunk(500, function($companies) use ($file) {
                foreach ($companies as $company) {
                    fputcsv($file, [
                        $company->siren,
                        $company->name,
                        $company->city,
                        $company->postal_code,
                        $company->naf_code,
                        $company->ape_label,
                        $company->effectifs,
                        $company->opportunityScore->score ?? '',
                        $company->opportunityScore->level_label ?? '',
                        $company->opportunityScore->confidence_label ?? '',
                        $company->health_status,
                        $company->creation_date,
                        $company->valuation->valuation_min ?? '',
                        $company->valuation->valuation_median ?? '',
                        $company->valuation->valuation_max ?? '',
                        $company->valuation->confidence ?? '',
                    ], ';');
                }
            });

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Retourne un identifiant visiteur persistant via cookie (1 an).
     * Remplace session()->getId() pour survivre aux fermetures de navigateur.
     */
    private function getVisitorId(): string
    {
        $cookieName = 'ma_visitor_id';

        if ($visitorId = request()->cookie($cookieName)) {
            return $visitorId;
        }

        $visitorId = Str::uuid()->toString();
        cookie()->queue($cookieName, $visitorId, 60 * 24 * 365); // 1 an
        return $visitorId;
    }

    /**
     * Applique les filtres communs à list() et exportCsv()
     */
    private function applyFilters(Builder $query, OpportunityFilterRequest $request): Builder
    {
        if ($request->filled('score_min')) {
            $query->whereHas('opportunityScore', function($q) use ($request) {
                $q->where('score', '>=', $request->score_min);
            });
        }

        if ($request->filled('score_max')) {
            $query->whereHas('opportunityScore', function($q) use ($request) {
                $q->where('score', '<=', $request->score_max);
            });
        }

        if ($request->has('level') && !empty($request->level)) {
            $levels = is_array($request->level) ? $request->level : [$request->level];
            $query->whereHas('opportunityScore', function($q) use ($levels) {
                $q->whereIn('level', $levels);
            });
        }

        if ($request->has('sectors') && !empty($request->sectors)) {
            $sectors = is_array($request->sectors) ? $request->sectors : [$request->sectors];
            $query->where(function($q) use ($sectors) {
                foreach ($sectors as $sector) {
                    $q->orWhere('naf_code', 'LIKE', $sector . '%');
                }
            });
        }

        if ($request->has('departments') && !empty($request->departments)) {
            $departments = is_array($request->departments) ? $request->departments : [$request->departments];
            $query->where(function($q) use ($departments) {
                foreach ($departments as $dept) {
                    $q->orWhere('postal_code', 'LIKE', $dept . '%');
                }
            });
        }

        if ($request->filled('effectifs_min')) {
            $query->where('effectifs', '>=', $request->effectifs_min);
        }

        if ($request->filled('effectifs_max')) {
            $query->where('effectifs', '<=', $request->effectifs_max);
        }

        if ($request->has('health_status') && !empty($request->health_status)) {
            $statuses = is_array($request->health_status) ? $request->health_status : [$request->health_status];
            $query->whereIn('health_status', $statuses);
        }

        if ($request->filled('valuation_min')) {
            $query->whereHas('valuation', function($q) use ($request) {
                $q->where('valuation_median', '>=', $request->valuation_min);
            });
        }

        if ($request->filled('valuation_max')) {
            $query->whereHas('valuation', function($q) use ($request) {
                $q->where('valuation_median', '<=', $request->valuation_max);
            });
        }

        if ($request->filled('has_valuation') && $request->has_valuation === 'true') {
            $query->whereHas('valuation');
        }

        if ($request->filled('favorites_only') && $request->favorites_only === 'true') {
            $sessionId = $this->getVisitorId();
            $query->whereHas('favorites', function($q) use ($sessionId) {
                $q->where('session_id', $sessionId);
            });
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('name', 'LIKE', "%{$search}%")
                  ->orWhere('siren', 'LIKE', "%{$search}%")
                  ->orWhere('city', 'LIKE', "%{$search}%");
            });
        }

        return $query;
    }
}
