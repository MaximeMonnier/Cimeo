<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Favorite;
use App\Services\AnnuaireEntreprisesService;
use App\Services\InfogreffeService;
use App\Services\InpiEnrichmentService;
use App\Services\PappersService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;

class MesDonneesController extends Controller
{
    public function index(Request $request): Response
    {
        $visitorId = $this->getVisitorId($request);

        // Entreprises ajoutées manuellement
        $suivies = Company::where('source', 'manual')
            ->with([
                'opportunityScore:id,company_id,score,level,confidence',
                'valuation:id,company_id,valuation_median,confidence',
            ])
            ->withCount(['financialData', 'officers', 'difficultyReasons'])
            ->orderByDesc('created_at')
            ->limit(100)
            ->get()
            ->map(fn($c) => $this->formatCompany($c, $visitorId));

        // Favoris de ce visiteur
        $favoriteIds = Favorite::where('session_id', $visitorId)
            ->pluck('company_id');

        $favoritesMap = Favorite::where('session_id', $visitorId)
            ->whereIn('company_id', $favoriteIds)
            ->get()
            ->keyBy('company_id');

        $favoris = Company::whereIn('id', $favoriteIds)
            ->with([
                'opportunityScore:id,company_id,score,level,confidence',
                'valuation:id,company_id,valuation_median,confidence',
            ])
            ->get()
            ->map(function ($c) use ($visitorId, $favoritesMap) {
                $fav  = $favoritesMap->get($c->id);
                $data = $this->formatCompany($c, $visitorId);
                $data['favorite_note'] = $fav?->notes;
                $data['is_favorite']   = true;
                return $data;
            });

        return Inertia::render('MesDonnees', [
            'suivies'  => $suivies,
            'favoris'  => $favoris,
        ]);
    }

    /**
     * Enrichissement Annuaire Entreprises (gratuit).
     * POST /api/companies/{siren}/enrich/annuaire
     */
    public function enrichAnnuaire(Request $request, string $siren, AnnuaireEntreprisesService $service): JsonResponse
    {
        if (! preg_match('/^\d{9}$/', $siren)) {
            return response()->json(['success' => false, 'message' => 'SIREN invalide.'], 422);
        }

        $key = 'enrich_annuaire:' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 20)) {
            return response()->json(['success' => false, 'message' => 'Trop de requêtes. Réessayez dans un instant.'], 429);
        }
        RateLimiter::hit($key, 60);

        $company = Company::where('siren', $siren)->firstOrFail();
        $success = $service->enrichCompany($company);

        return response()->json([
            'success' => $success,
            'message' => $success ? 'Données Annuaire mises à jour.' : 'Aucune donnée trouvée.',
            'company' => $this->formatCompany($company->fresh(['opportunityScore', 'valuation']), ''),
        ]);
    }

    /**
     * Enrichissement Pappers (payant ~0.10€).
     * POST /api/companies/{siren}/enrich/pappers
     */
    public function enrichPappers(Request $request, string $siren, PappersService $service): JsonResponse
    {
        if (! preg_match('/^\d{9}$/', $siren)) {
            return response()->json(['success' => false, 'message' => 'SIREN invalide.'], 422);
        }

        $key = 'enrich_pappers:' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json(['success' => false, 'message' => 'Trop de requêtes Pappers. Réessayez dans un instant.'], 429);
        }
        RateLimiter::hit($key, 60);

        $company = Company::where('siren', $siren)->firstOrFail();
        $success = $service->enrichCompany($company);

        return response()->json([
            'success' => $success,
            'message' => $success ? 'Données financières et dirigeants mis à jour.' : 'Enrichissement Pappers échoué.',
            'company' => $this->formatCompany($company->fresh(['opportunityScore', 'valuation']), ''),
        ]);
    }

    /**
     * Enrichissement INPI (brevets et marques, gratuit).
     * POST /api/companies/{siren}/enrich/inpi
     */
    public function enrichInpi(Request $request, string $siren, InpiEnrichmentService $service): JsonResponse
    {
        if (! preg_match('/^\d{9}$/', $siren)) {
            return response()->json(['success' => false, 'message' => 'SIREN invalide.'], 422);
        }

        $key = 'enrich_inpi:' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            return response()->json(['success' => false, 'message' => 'Trop de requêtes INPI. Réessayez dans un instant.'], 429);
        }
        RateLimiter::hit($key, 60);

        $company = Company::where('siren', $siren)->firstOrFail();
        $result  = $service->enrichCompany($company);

        return response()->json([
            'success' => ! empty($result['patents']) || ! empty($result['trademarks']),
            'message' => 'Données INPI (brevets/marques) mises à jour.',
            'brevets'  => count($result['patents'] ?? []),
            'marques'  => count($result['trademarks'] ?? []),
        ]);
    }

    /**
     * Enrichissement Infogreffe Open Data (comptes annuels, gratuit).
     * POST /api/companies/{siren}/enrich/infogreffe
     */
    public function enrichInfogreffe(Request $request, string $siren, InfogreffeService $service): JsonResponse
    {
        if (! preg_match('/^\d{9}$/', $siren)) {
            return response()->json(['success' => false, 'message' => 'SIREN invalide.'], 422);
        }

        $key = 'enrich_infogreffe:' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 20)) {
            return response()->json(['success' => false, 'message' => 'Trop de requêtes. Réessayez dans un instant.'], 429);
        }
        RateLimiter::hit($key, 60);

        $company = Company::where('siren', $siren)->firstOrFail();
        $success = $service->enrichCompany($company);

        return response()->json([
            'success' => $success,
            'message' => $success ? 'Comptes annuels Infogreffe mis à jour.' : 'Aucune donnée trouvée sur Infogreffe.',
            'company' => $this->formatCompany($company->fresh(['opportunityScore', 'valuation']), ''),
        ]);
    }

    /**
     * Suppression d'une entreprise suivie manuellement.
     * DELETE /api/companies/{siren}/untrack
     */
    public function untrack(string $siren): JsonResponse
    {
        if (! preg_match('/^\d{9}$/', $siren)) {
            return response()->json(['success' => false, 'message' => 'SIREN invalide.'], 422);
        }

        $company = Company::where('siren', $siren)->where('source', 'manual')->firstOrFail();

        // Ne supprimer que si pas de procédure — éviter la perte de données BODACC
        if ($company->is_target) {
            // Rétrogradation : marquer comme bodacc plutôt que supprimer
            $company->update(['source' => 'bodacc']);
        } else {
            $company->delete();
        }

        return response()->json(['success' => true]);
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    private function formatCompany(Company $company, string $visitorId): array
    {
        $hasFinancials = $company->financial_data_count > 0
            ?? $company->financialData()->exists();
        $hasOfficers   = $company->officers_count > 0
            ?? $company->officers()->exists();
        $hasInpi       = (bool) $company->inpi_enriched_at;

        return [
            'id'            => $company->id,
            'siren'         => $company->siren,
            'name'          => $company->name,
            'city'          => $company->city,
            'naf_code'      => $company->naf_code,
            'ape_label'     => $company->ape_label,
            'health_status' => $company->health_status,
            'is_target'     => $company->is_target,
            'effectifs'     => $company->effectifs,
            'source'        => $company->source,
            'created_at'    => $company->created_at?->toDateString(),
            'enrichments'   => [
                'annuaire' => (bool) $company->city,
                'pappers'  => $hasFinancials || $hasOfficers,
                'inpi'     => $hasInpi,
            ],
            'opportunity_score' => $company->opportunityScore ? [
                'score'      => $company->opportunityScore->score,
                'level'      => $company->opportunityScore->level,
                'confidence' => $company->opportunityScore->confidence,
            ] : null,
            'valuation' => $company->valuation ? [
                'valuation_median' => $company->valuation->valuation_median,
                'confidence'       => $company->valuation->confidence,
            ] : null,
        ];
    }

    private function getVisitorId(Request $request): string
    {
        $cookieName = 'ma_visitor_id';
        if ($visitorId = $request->cookie($cookieName)) {
            return $visitorId;
        }
        $visitorId = \Illuminate\Support\Str::uuid()->toString();
        cookie()->queue($cookieName, $visitorId, 60 * 24 * 90);
        return $visitorId;
    }
}
