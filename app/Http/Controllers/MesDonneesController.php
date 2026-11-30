<?php

namespace App\Http\Controllers;

use App\Domaines\Identite\Portes\RetirerEntreprise;
use App\Http\Controllers\Concerns\ApiResponds;
use App\Http\Controllers\Concerns\HandlesVisitorCookie;
use App\Models\Company;
use App\Models\Favorite;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MesDonneesController extends Controller
{
    use ApiResponds, HandlesVisitorCookie;

    public function index(Request $request): Response
    {
        $visitorId = $this->getVisitorId();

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
            ])
            ->get()
            ->map(function ($c) use ($visitorId, $favoritesMap) {
                $fav = $favoritesMap->get($c->id);
                $data = $this->formatCompany($c, $visitorId);
                $data['favorite_note'] = $fav?->notes;
                $data['is_favorite'] = true;

                return $data;
            });

        return Inertia::render('MesDonnees', [
            'favoris' => $favoris,
        ]);
    }

    /**
     * Suppression d'une entreprise suivie manuellement.
     * DELETE /api/companies/{siren}/untrack
     */
    public function untrack(string $siren, RetirerEntreprise $retirer): JsonResponse
    {
        if (! preg_match('/^\d{9}$/', $siren)) {
            return $this->apiError('SIREN invalide.', 422);
        }

        $company = Company::where('siren', $siren)->where('source', 'manual')->firstOrFail();

        $retirer->retirer($company);

        return $this->apiSuccess();
    }

    // Helpers

    private function formatCompany(Company $company, string $visitorId): array
    {
        return [
            'id' => $company->id,
            'siren' => $company->siren,
            'name' => $company->name,
            'city' => $company->city,
            'naf_code' => $company->naf_code,
            'ape_label' => $company->ape_label,
            'health_status' => $company->health_status,
            'is_target' => $company->is_target,
            'effectifs' => $company->effectifs,
            'source' => $company->source,
            'created_at' => $company->created_at?->toDateString(),
            'opportunity_score' => $company->opportunityScore ? [
                'score' => $company->opportunityScore->score,
                'level' => $company->opportunityScore->level,
                'confidence' => $company->opportunityScore->confidence,
            ] : null,
            'valuation' => $company->valuation ? [
                'valuation_median' => $company->valuation->valuation_median,
                'confidence' => $company->valuation->confidence,
            ] : null,
        ];
    }
}
