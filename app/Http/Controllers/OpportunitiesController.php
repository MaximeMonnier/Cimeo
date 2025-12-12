<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Favorite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class OpportunitiesController extends Controller
{
    /**
     * Affiche la page Opportunités
     */
    public function index(): Response
    {
        // Récupérer les options de filtres pour les selects
        $sectors = Company::query()
            ->whereHas('opportunityScore')
            ->whereNotNull('naf_code')
            ->select('naf_code', 'ape_label')
            ->distinct()
            ->orderBy('naf_code')
            ->get()
            ->map(fn($c) => [
                'value' => substr($c->naf_code, 0, 2),
                'label' => substr($c->naf_code, 0, 2) . ' - ' . ($c->ape_label ? substr($c->ape_label, 0, 40) : 'Secteur inconnu'),
            ])
            ->unique('value')
            ->values();

        $departments = Company::query()
            ->whereHas('opportunityScore')
            ->whereNotNull('postal_code')
            ->select(DB::raw('SUBSTRING(postal_code, 1, 2) as dept'))
            ->distinct()
            ->orderBy('dept')
            ->get()
            ->pluck('dept')
            ->filter()
            ->values();

        return Inertia::render('Opportunites', [
            'sectors' => $sectors,
            'departments' => $departments,
        ]);
    }

    /**
     * API pour récupérer les opportunités avec filtres
     */
    public function list(Request $request)
    {
        $query = Company::query()
            ->whereHas('opportunityScore')
            ->with(['opportunityScore', 'valuation']);

        // Filtres
        if ($request->has('score_min')) {
            $query->whereHas('opportunityScore', function($q) use ($request) {
                $q->where('score', '>=', $request->score_min);
            });
        }

        if ($request->has('score_max')) {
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

        if ($request->has('effectifs_min')) {
            $query->where('effectifs', '>=', $request->effectifs_min);
        }

        if ($request->has('effectifs_max')) {
            $query->where('effectifs', '<=', $request->effectifs_max);
        }

        if ($request->has('health_status') && !empty($request->health_status)) {
            $statuses = is_array($request->health_status) ? $request->health_status : [$request->health_status];
            $query->whereIn('health_status', $statuses);
        }

        // Filtres de valorisation
        if ($request->has('valuation_min')) {
            $query->whereHas('valuation', function($q) use ($request) {
                $q->where('valuation_median', '>=', $request->valuation_min);
            });
        }

        if ($request->has('valuation_max')) {
            $query->whereHas('valuation', function($q) use ($request) {
                $q->where('valuation_median', '<=', $request->valuation_max);
            });
        }

        if ($request->has('has_valuation') && $request->has_valuation === 'true') {
            $query->whereHas('valuation');
        }

        if ($request->has('favorites_only') && $request->favorites_only === 'true') {
            $sessionId = session()->getId();
            $query->whereHas('favorites', function($q) use ($sessionId) {
                $q->where('session_id', $sessionId);
            });
        }

        // Recherche texte
        if ($request->has('search') && !empty($request->search)) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('name', 'LIKE', "%{$search}%")
                  ->orWhere('siren', 'LIKE', "%{$search}%")
                  ->orWhere('city', 'LIKE', "%{$search}%");
            });
        }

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
        $sessionId = session()->getId();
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
        $sessionId = session()->getId();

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
    public function exportCsv(Request $request)
    {
        $query = Company::query()
            ->whereHas('opportunityScore')
            ->with(['opportunityScore', 'valuation']);

        // Appliquer les mêmes filtres que list()
        if ($request->has('score_min')) {
            $query->whereHas('opportunityScore', function($q) use ($request) {
                $q->where('score', '>=', $request->score_min);
            });
        }

        if ($request->has('score_max')) {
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

        if ($request->has('favorites_only') && $request->favorites_only === 'true') {
            $sessionId = session()->getId();
            $query->whereHas('favorites', function($q) use ($sessionId) {
                $q->where('session_id', $sessionId);
            });
        }

        $companies = $query->get();

        $filename = 'opportunites_' . date('Y-m-d_His') . '.csv';
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function() use ($companies) {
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

            // Données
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

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
