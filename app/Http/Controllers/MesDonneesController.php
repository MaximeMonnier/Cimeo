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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use App\Http\Controllers\Concerns\ApiResponds;
use App\Support\CacheKeys;
use App\Http\Controllers\Concerns\HandlesVisitorCookie;
use Inertia\Inertia;
use Inertia\Response;

class MesDonneesController extends Controller
{
    use HandlesVisitorCookie, ApiResponds;

    public function index(Request $request): Response
    {
        $visitorId = $this->getVisitorId();

        // Entreprises ajoutées manuellement
        $suivies = Company::where('source', 'manual')
            ->with([
                'opportunityScore:id,company_id,score,level,confidence',
                'valuation:id,company_id,valuation_median,confidence',
            ])
            ->withCount([
                'financialData',
                'officers',
                'difficultyReasons',
                'financialData as pappers_financial_data_count' => fn ($q) => $q->where('source', 'pappers'),
                'officers as pappers_officers_count' => fn ($q) => $q->where('source', 'pappers'),
                'financialData as infogreffe_data_count' => fn ($q) => $q->where('source', 'infogreffe'),
            ])
            ->orderByDesc('created_at')
            ->limit(100)
            ->get()
            ->map(fn($c) => $this->formatCompany($c, $visitorId));

        // Favoris de ce visiteur
        $favoritesMap = Favorite::where('session_id', $visitorId)
            ->get()
            ->keyBy('company_id');

        $favoriteIds = $favoritesMap->keys();

        $favoris = Company::whereIn('id', $favoriteIds)
            ->with([
                'opportunityScore:id,company_id,score,level,confidence',
                'valuation:id,company_id,valuation_median,confidence',
            ])
            ->withCount([
                'financialData',
                'officers',
                'difficultyReasons',
                'financialData as pappers_financial_data_count' => fn ($q) => $q->where('source', 'pappers'),
                'officers as pappers_officers_count' => fn ($q) => $q->where('source', 'pappers'),
                'financialData as infogreffe_data_count' => fn ($q) => $q->where('source', 'infogreffe'),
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
            return $this->apiError('SIREN invalide.', 422);
        }

        $key = 'enrich_annuaire:' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 20)) {
            return $this->apiError('Trop de requêtes. Réessayez dans un instant.', 429);
        }
        RateLimiter::hit($key, 60);

        $company = Company::where('siren', $siren)->firstOrFail();
        $success = $service->enrichCompany($company);

        if ($success) {
            $this->forgetCompanyCache();
        }

        return $this->apiResult(
            $success,
            ['company' => $this->formatCompany($company->fresh(['opportunityScore', 'valuation']), '')],
            $success ? 'Données Annuaire mises à jour.' : 'Aucune donnée trouvée.',
        );
    }

    /**
     * Enrichissement Pappers (payant ~0.10€).
     * POST /api/companies/{siren}/enrich/pappers
     */
    public function enrichPappers(Request $request, string $siren, PappersService $service): JsonResponse
    {
        if (! preg_match('/^\d{9}$/', $siren)) {
            return $this->apiError('SIREN invalide.', 422);
        }

        $key = 'enrich_pappers:' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return $this->apiError('Trop de requêtes Pappers. Réessayez dans un instant.', 429);
        }
        RateLimiter::hit($key, 60);

        $company = Company::where('siren', $siren)->firstOrFail();
        $success = $service->enrichCompany($company);

        if ($success) {
            $this->forgetCompanyCache();
        }

        return $this->apiSuccess(
            ['company' => $this->formatCompany($company->fresh(['opportunityScore', 'valuation']), '')],
            $success ? 'Données financières et dirigeants mis à jour.' : 'Enrichissement Pappers échoué.',
        );
    }

    /**
     * Enrichissement INPI (brevets et marques, gratuit).
     * POST /api/companies/{siren}/enrich/inpi
     */
    public function enrichInpi(Request $request, string $siren, InpiEnrichmentService $service): JsonResponse
    {
        if (! preg_match('/^\d{9}$/', $siren)) {
            return $this->apiError('SIREN invalide.', 422);
        }

        $key = 'enrich_inpi:' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            return $this->apiError('Trop de requêtes INPI. Réessayez dans un instant.', 429);
        }
        RateLimiter::hit($key, 60);

        $company = Company::where('siren', $siren)->firstOrFail();
        $result  = $service->enrichCompany($company);

        $success = ! ($result['skipped'] ?? false)
            && ! ($result['not_found'] ?? false)
            && (($result['error'] ?? null) === null);

        if ($success) {
            $this->forgetCompanyCache();
        }

        return $this->apiSuccess([
            'brevets' => count($result['patents'] ?? []),
            'marques' => count($result['trademarks'] ?? []),
        ], 'Données INPI (brevets/marques) mises à jour.');
    }

    /**
     * Enrichissement Infogreffe Open Data (comptes annuels, gratuit).
     * POST /api/companies/{siren}/enrich/infogreffe
     */
    public function enrichInfogreffe(Request $request, string $siren, InfogreffeService $service): JsonResponse
    {
        if (! preg_match('/^\d{9}$/', $siren)) {
            return $this->apiError('SIREN invalide.', 422);
        }

        $key = 'enrich_infogreffe:' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 20)) {
            return $this->apiError('Trop de requêtes. Réessayez dans un instant.', 429);
        }
        RateLimiter::hit($key, 60);

        $company = Company::where('siren', $siren)->firstOrFail();
        $success = $service->enrichCompany($company);

        if ($success) {
            $this->forgetCompanyCache();
        }

        return $this->apiSuccess(
            ['company' => $this->formatCompany($company->fresh(['opportunityScore', 'valuation']), '')],
            $success ? 'Comptes annuels Infogreffe mis à jour.' : 'Aucune donnée trouvée sur Infogreffe.',
        );
    }

    /**
     * Suppression d'une entreprise suivie manuellement.
     * DELETE /api/companies/{siren}/untrack
     */
    public function untrack(string $siren): JsonResponse
    {
        if (! preg_match('/^\d{9}$/', $siren)) {
            return $this->apiError('SIREN invalide.', 422);
        }

        $company = Company::where('siren', $siren)->where('source', 'manual')->firstOrFail();

        // Ne supprimer que si pas de procédure — éviter la perte de données BODACC
        if ($company->is_target) {
            // Rétrogradation : marquer comme bodacc plutôt que supprimer
            $company->update(['source' => 'bodacc']);
        } else {
            $company->delete();
        }

        return $this->apiSuccess();
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    private function formatCompany(Company $company, string $visitorId): array
    {
        $hasPappersFinancials = isset($company->pappers_financial_data_count)
            ? $company->pappers_financial_data_count > 0
            : $company->financialData()->where('source', 'pappers')->exists();
        $hasPappersOfficers   = isset($company->pappers_officers_count)
            ? $company->pappers_officers_count > 0
            : $company->officers()->where('source', 'pappers')->exists();
        $hasInpi              = (bool) $company->inpi_enriched_at;
        $hasInfogreffe        = isset($company->infogreffe_data_count)
            ? $company->infogreffe_data_count > 0
            : $company->financialData()->where('source', 'infogreffe')->exists();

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
                'annuaire'   => (bool) $company->city,
                'pappers'    => $hasPappersFinancials || $hasPappersOfficers,
                'inpi'       => $hasInpi,
                'infogreffe' => $hasInfogreffe,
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

    private function forgetCompanyCache(): void
    {
        Cache::forget(CacheKeys::DASHBOARD_TOP_OPPORTUNITIES);
        Cache::forget(CacheKeys::ANALYTICS_TOP_OPPORTUNITIES);
    }

}
