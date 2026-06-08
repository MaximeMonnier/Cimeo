<?php

namespace App\Http\Controllers;

use App\Models\Favorite;
use App\Repository\CompanyRepository;
use App\Repository\VendeurRepository;
use App\Http\Requests\OpportunityFilterRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use App\Http\Controllers\Concerns\ApiResponds;
use App\Http\Controllers\Concerns\HandlesVisitorCookie;
use App\Http\Controllers\Concerns\SanitizesCsvOutput;
use App\Support\CacheKeys;
use Inertia\Response;

class OpportunitiesController extends Controller
{
    use HandlesVisitorCookie, SanitizesCsvOutput, ApiResponds;

    public function __construct(
        protected CompanyRepository $repository,
        protected VendeurRepository $vendeurRepository,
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

        return Inertia::render('Entreprises', [
            'sectors'      => $sectors,
            'departments'  => $departments,
            'stats'        => $stats,
            'initial_mode' => 'opportunities',
        ]);
    }

    /**
     * API pour récupérer les opportunités avec filtres
     */
    public function list(OpportunityFilterRequest $request)
    {
        $filters = array_merge($request->validated(), [
            '_visitor_id'         => $this->getVisitorId(),
            'plan_cession_sirens' => $this->vendeurRepository->getPlanCessionSirens(),
        ]);

        $companies = $this->repository->getPaginatedOpportunities(
            $filters,
            $request->get('sort_by', 'score'),
            $request->get('sort_order', 'desc'),
            $request->get('per_page', 20),
        );

        // La décoration is_favorite / favorite_note est gérée dans getPaginatedOpportunities()
        // via _visitor_id — réponse brute requise par le hook usePaginatedFetch côté frontend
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
            return $this->apiSuccess(['is_favorite' => false, 'favorite_note' => null], 'Retiré des favoris');
        } else {
            Favorite::create([
                'company_id' => $validated['company_id'],
                'session_id' => $sessionId,
                'notes'      => $validated['notes'] ?? null,
            ]);

            return $this->apiSuccess(
                ['is_favorite' => true, 'favorite_note' => $validated['notes'] ?? null],
                'Ajouté aux favoris',
            );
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
            return $this->apiError('Favori introuvable', 404);
        }

        $favorite->update(['notes' => $request->input('notes')]);

        return $this->apiSuccess(['favorite_note' => $favorite->notes], 'Note mise à jour');
    }

    /**
     * Export CSV des opportunités
     */
    public function exportCsv(OpportunityFilterRequest $request)
    {
        $filters = array_merge($request->validated(), [
            '_visitor_id'         => $this->getVisitorId(),
            'plan_cession_sirens' => $this->vendeurRepository->getPlanCessionSirens(),
        ]);
        $query   = $this->repository->getOpportunitiesForExport($filters);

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
     * KPIs globaux pour la page Opportunités (mis en cache 30 min)
     */
    private function computeStats(): array
    {
        return Cache::remember(CacheKeys::OPPORTUNITIES_STATS, CacheKeys::TTL_SHORT, fn() =>
            $this->repository->getOpportunitiesStats()
        );
    }
}
