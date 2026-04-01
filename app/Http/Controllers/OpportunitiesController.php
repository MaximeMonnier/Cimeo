<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Favorite;
use App\Repository\CompanyRepository;
use Illuminate\Database\Eloquent\Builder;
use App\Http\Requests\OpportunityFilterRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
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
     * Affiche la page Opportunités dédiée
     */
    public function index(): Response
    {
        $sectors = $this->repository->getDistinctSectors(true);
        $departments = $this->repository->getDistinctDepartments(true);

        $stats = $this->computeStats();

        return Inertia::render('Opportunites', [
            'sectors'     => $sectors,
            'departments' => $departments,
            'stats'       => $stats,
        ]);
    }

    /**
     * API pour récupérer les opportunités avec filtres
     */
    public function list(OpportunityFilterRequest $request)
    {
        $query = Company::query()
            ->whereHas('opportunityScore')
            ->with(['opportunityScore', 'valuation'])
            ->withCount('financialData');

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
        } elseif ($sortBy === 'procedure_date') {
            $query->orderBy('procedure_date', $sortOrder);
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

        // Ajouter le flag is_favorite + favorite_note
        $favorites = Favorite::where('session_id', $sessionId)
            ->get()
            ->keyBy('company_id');

        $companies->getCollection()->transform(function ($company) use ($favorites) {
            $fav = $favorites->get($company->id);
            $company->is_favorite = !is_null($fav);
            $company->favorite_note = $fav?->notes;
            return $company;
        });

        return response()->json($companies);
    }

    /**
     * Ajouter ou retirer une entreprise des favoris
     */
    public function toggleFavorite(Request $request, $companyId)
    {
        $request->merge(['company_id' => $companyId]);
        $validated = $request->validate([
            'company_id' => 'required|integer|exists:companies,id,deleted_at,NULL',
            'notes'      => 'nullable|string|max:1000',
        ]);

        $sessionId = $this->getVisitorId();

        $favorite = Favorite::where('company_id', $validated['company_id'])
            ->where('session_id', $sessionId)
            ->first();

        if ($favorite) {
            $favorite->delete();
            return response()->json([
                'success'       => true,
                'is_favorite'   => false,
                'favorite_note' => null,
                'message'       => 'Retiré des favoris',
            ]);
        } else {
            Favorite::create([
                'company_id' => $validated['company_id'],
                'session_id' => $sessionId,
                'notes'      => $validated['notes'] ?? null,
            ]);

            return response()->json([
                'success'       => true,
                'is_favorite'   => true,
                'favorite_note' => $validated['notes'] ?? null,
                'message'       => 'Ajouté aux favoris',
            ]);
        }
    }

    /**
     * Mettre à jour la note d'un favori
     */
    public function updateFavoriteNote(Request $request, $companyId)
    {
        $request->merge(['company_id' => $companyId]);
        $request->validate([
            'company_id' => 'required|integer|exists:companies,id,deleted_at,NULL',
            'notes'      => 'nullable|string|max:1000',
        ]);
        $sessionId = $this->getVisitorId();

        $favorite = Favorite::where('company_id', $companyId)
            ->where('session_id', $sessionId)
            ->first();

        if (!$favorite) {
            return response()->json(['success' => false, 'message' => 'Favori introuvable'], 404);
        }

        $favorite->update(['notes' => $request->input('notes')]);

        return response()->json([
            'success'       => true,
            'favorite_note' => $favorite->notes,
            'message'       => 'Note mise à jour',
        ]);
    }

    /**
     * Export CSV des opportunités
     */
    public function exportCsv(OpportunityFilterRequest $request)
    {
        $query = Company::query()
            ->whereHas('opportunityScore')
            ->with(['opportunityScore', 'valuation'])
            ->withCount('financialData');

        $query = $this->applyFilters($query, $request);

        $filename = 'opportunites_' . date('Y-m-d_His') . '.csv';
        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($query) {
            $file = fopen('php://output', 'w');

            // BOM UTF-8 pour Excel
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

            // En-têtes
            fputcsv($file, [
                'SIREN',
                'Nom',
                'Ville',
                'Code Postal',
                'Secteur (NAF)',
                'Activité',
                'Effectifs',
                'Statut Santé',
                'Date Procédure',
                'Score',
                'Niveau',
                'Confiance Score',
                'Données Pappers',
                'Valorisation Min (€)',
                'Valorisation Médiane (€)',
                'Valorisation Max (€)',
                'Confiance Valorisation',
                'Date Création',
            ], ';');

            // Données par blocs de 500 pour éviter les pics mémoire
            $query->chunk(500, function ($companies) use ($file) {
                foreach ($companies as $company) {
                    fputcsv($file, [
                        $company->siren,
                        $this->sanitizeCsvField((string) ($company->name ?? '')),
                        $this->sanitizeCsvField((string) ($company->city ?? '')),
                        $company->postal_code,
                        $company->naf_code,
                        $this->sanitizeCsvField((string) ($company->ape_label ?? '')),
                        $company->effectifs,
                        $this->sanitizeCsvField((string) ($company->health_status ?? '')),
                        $company->procedure_date,
                        $company->opportunityScore->score ?? '',
                        $company->opportunityScore->level_label ?? '',
                        $company->opportunityScore->confidence ?? '',
                        $company->financial_data_count > 0 ? 'Oui' : 'Non',
                        $company->valuation->valuation_min ?? '',
                        $company->valuation->valuation_median ?? '',
                        $company->valuation->valuation_max ?? '',
                        $company->valuation->confidence ?? '',
                        $company->creation_date,
                    ], ';');
                }
            });

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Protège un champ CSV contre l'injection de formule Excel.
     * Préfixe avec une apostrophe si la valeur commence par =, +, -, @, TAB ou CR.
     */
    private function sanitizeCsvField(string $value): string
    {
        if ($value !== '' && in_array(ltrim($value)[0] ?? '', ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }
        return $value;
    }

    /**
     * Retourne un identifiant visiteur persistant via cookie (90 jours).
     * TODO: remplacer par auth utilisateur (Phase 3 - voir CLAUDE.md section 9)
     */
    private function getVisitorId(): string
    {
        $cookieName = 'ma_visitor_id';

        if ($visitorId = request()->cookie($cookieName)) {
            return $visitorId;
        }

        $visitorId = Str::uuid()->toString();
        cookie()->queue($cookieName, $visitorId, 60 * 24 * 90);
        return $visitorId;
    }

    /**
     * KPIs globaux pour la page Opportunités (mis en cache 30 min)
     */
    private function computeStats(): array
    {
        return Cache::remember('opportunities.stats', 1800, function () {
            $byLevel = DB::table('opportunity_scores')
                ->select('level', DB::raw('count(*) as count'))
                ->groupBy('level')
                ->pluck('count', 'level')
                ->toArray();

            $withValuation = Company::query()
                ->whereHas('opportunityScore')
                ->whereHas('valuation')
                ->count();

            $withFinancialData = Company::query()
                ->whereHas('opportunityScore')
                ->whereHas('financialData')
                ->count();

            $avgScore = DB::table('opportunity_scores')->avg('score');

            $recentCount = Company::query()
                ->whereHas('opportunityScore')
                ->where('procedure_date', '>=', now()->subMonths(3))
                ->count();

            return [
                'total'               => Company::query()->whereHas('opportunityScore')->count(),
                'by_level'            => [
                    'excellent' => $byLevel['excellent'] ?? 0,
                    'good'      => $byLevel['good'] ?? 0,
                    'medium'    => $byLevel['medium'] ?? 0,
                    'low'       => $byLevel['low'] ?? 0,
                ],
                'with_valuation'      => $withValuation,
                'with_financial_data' => $withFinancialData,
                'avg_score'           => round($avgScore ?? 0, 1),
                'recent_3months'      => $recentCount,
            ];
        });
    }

    /**
     * Applique les filtres communs à list() et exportCsv()
     */
    private function applyFilters(Builder $query, OpportunityFilterRequest $request): Builder
    {
        if ($request->filled('score_min')) {
            $query->whereHas('opportunityScore', function ($q) use ($request) {
                $q->where('score', '>=', $request->score_min);
            });
        }

        if ($request->filled('score_max')) {
            $query->whereHas('opportunityScore', function ($q) use ($request) {
                $q->where('score', '<=', $request->score_max);
            });
        }

        if ($request->has('level') && !empty($request->level)) {
            $levels = is_array($request->level) ? $request->level : [$request->level];
            $query->whereHas('opportunityScore', function ($q) use ($levels) {
                $q->whereIn('level', $levels);
            });
        }

        if ($request->has('sectors') && !empty($request->sectors)) {
            $sectors = is_array($request->sectors) ? $request->sectors : [$request->sectors];
            $query->where(function ($q) use ($sectors) {
                foreach ($sectors as $sector) {
                    $q->orWhere('naf_code', 'LIKE', $sector . '%');
                }
            });
        }

        if ($request->has('departments') && !empty($request->departments)) {
            $departments = is_array($request->departments) ? $request->departments : [$request->departments];
            $query->where(function ($q) use ($departments) {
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
            $query->whereHas('valuation', function ($q) use ($request) {
                $q->where('valuation_median', '>=', $request->valuation_min);
            });
        }

        if ($request->filled('valuation_max')) {
            $query->whereHas('valuation', function ($q) use ($request) {
                $q->where('valuation_median', '<=', $request->valuation_max);
            });
        }

        if ($request->filled('has_valuation') && $request->has_valuation === 'true') {
            $query->whereHas('valuation');
        }

        if ($request->filled('has_financial_data') && $request->has_financial_data === 'true') {
            $query->whereHas('financialData');
        }

        if ($request->filled('procedure_freshness')) {
            $cutoff = match ($request->procedure_freshness) {
                '3months' => now()->subMonths(3),
                '6months' => now()->subMonths(6),
                '1year'   => now()->subYear(),
                default   => null,
            };
            if ($cutoff) {
                $query->where('procedure_date', '>=', $cutoff);
            }
        }

        if ($request->filled('favorites_only') && $request->favorites_only === 'true') {
            $sessionId = $this->getVisitorId();
            $query->whereHas('favorites', function ($q) use ($sessionId) {
                $q->where('session_id', $sessionId);
            });
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            if ($search !== '') {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'LIKE', "%{$search}%")
                      ->orWhere('siren', 'LIKE', "%{$search}%")
                      ->orWhere('city', 'LIKE', "%{$search}%");
                });
            }
        }

        return $query;
    }
}
