<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesVisitorCookie;
use App\Http\Requests\SavedSearchRequest;
use App\Models\SavedSearch;
use Illuminate\Http\RedirectResponse;

/**
 * Recherches sauvegardées de la carte d'accueil (`/`) — création, renommage, suppression.
 *
 * ⚠️ Pas d'endpoint JSON, pas de trait `ApiResponds` : les écritures passent par
 * `router.post` / `router.patch` / `router.delete` côté Inertia et répondent par un
 * `back()`, qui re-rend la page avec la prop `savedSearches` à jour. `fetch()` est interdit
 * hors des exceptions listées dans `PATTERNS.md §5` (viewport de carte, polling,
 * enrichissement à la demande) — et sauvegarder un filtre n'en est pas une. Bénéfice
 * secondaire : Inertia porte le CSRF, il n'y a pas de 419 à gérer côté composant.
 *
 * ⚠️ Chaque action vérifie la PROPRIÉTÉ de la ligne (`session_id`), pas seulement son
 * existence. Le liage de modèle par id rendrait sinon les recherches de n'importe quel
 * visiteur renommables et supprimables par son voisin — c'est exactement la dette ouverte
 * sur `CompanyEnrichmentController::show()`, à ne pas reproduire.
 */
class SavedSearchController extends Controller
{
    use HandlesVisitorCookie;

    /**
     * Plafond par visiteur. Le menu doit rester parcourable, et la table ne grossit pas
     * toute seule : au-delà, on refuse plutôt que de purger silencieusement une recherche
     * que l'utilisateur croyait conservée.
     */
    private const MAX_PER_VISITOR = 50;

    public function store(SavedSearchRequest $request): RedirectResponse
    {
        $visitorId = $this->getVisitorId();
        $name      = $request->searchName();

        // Compté hors du nom courant : ré-enregistrer une recherche existante est une mise à
        // jour, elle ne doit pas être bloquée par un plafond déjà atteint.
        $existing = SavedSearch::where('session_id', $visitorId)
            ->where('name', $name)
            ->exists();

        if (! $existing && SavedSearch::where('session_id', $visitorId)->count() >= self::MAX_PER_VISITOR) {
            return back()->withErrors([
                'name' => 'Vous avez atteint '.self::MAX_PER_VISITOR.' recherches enregistrées. Supprimez-en une pour continuer.',
            ]);
        }

        SavedSearch::updateOrCreate(
            ['session_id' => $visitorId, 'name' => $name],
            ['query' => $request->normalizedQuery()],
        );

        return back(fallback: route('home'));
    }

    public function update(SavedSearchRequest $request, SavedSearch $savedSearch): RedirectResponse
    {
        $this->authorizeOwnership($savedSearch);

        $savedSearch->update(['name' => $request->searchName()]);

        return back(fallback: route('home'));
    }

    public function destroy(SavedSearch $savedSearch): RedirectResponse
    {
        $this->authorizeOwnership($savedSearch);

        $savedSearch->delete();

        return back(fallback: route('home'));
    }

    /** 404 et non 403 : l'existence d'une recherche appartenant à un autre visiteur ne le regarde pas. */
    private function authorizeOwnership(SavedSearch $savedSearch): void
    {
        abort_unless($savedSearch->session_id === $this->getVisitorId(), 404);
    }
}
