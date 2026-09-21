<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validation d'une recherche sauvegardée de la carte d'accueil (`/`).
 *
 * Rôle volontairement étroit : **borner** ce qu'on stocke, pas revalider les filtres.
 *
 * ⚠️ Les VALEURS des filtres ne sont pas contrôlées ici. Elles le sont au rejeu, par
 * `CarteController` (whitelists `LAYERS` / `TABLE_PER_PAGE_OPTIONS` / `SORTABLE`, bornes
 * `positiveIntOrNull()` / `ageBoundOrNull()`, sentinelle `tabs=['aucune']`) — une recherche
 * rejouée traverse exactement le même chemin qu'un filtre posé à la main. Recopier ces
 * règles ici créerait une deuxième source de vérité qui divergerait au prochain filtre
 * ajouté : c'est précisément ce qui a fait annoncer « 488 résultats » sur une catégorie
 * retirée de la liste (cf. `excludesAnnonces()`).
 */
class SavedSearchRequest extends FormRequest
{
    /**
     * Paramètres conservés dans une recherche sauvegardée.
     *
     * ⚠️ Liste de NOMS, pas de valeurs — c'est du nettoyage de bruit, pas un contrôle de
     * sécurité (le rejeu ignore de toute façon ce qu'il ne connaît pas). Elle sert surtout
     * à écarter ce qui n'a rien à faire dans une recherche « nommée » :
     *  – `page`   : rouvrir en page 7 n'a pas de sens sur des données rebâties chaque nuit ;
     *  – `counts` : détail de transport de la vue Tableau, pas un critère.
     *
     * ⚠️ Miroir des `data` envoyés par `Carte.tsx`. Un filtre ajouté là-bas et oublié ici
     * ne casse rien — il ne sera simplement pas mémorisé.
     */
    private const ALLOWED_PARAMS = [
        'tabs',
        'familles',
        'departements',
        'naf',
        'q',
        'eff_min',
        'eff_max',
        'age_min',
        'age_max',
        'since_days',
        'per_page',
        'sort',
        'dir',
        // Vue (carte / tableau) : pas un filtre — le backend l'ignore — mais l'utilisateur
        // enregistre ce qu'il a sous les yeux. Sans elle, une recherche prise sur la carte se
        // rouvrait dans le tableau.
        'view',
    ];

    /** Garde-fou de taille : au-delà, ce n'est plus une recherche mais un payload bricolé. */
    private const MAX_QUERY_LENGTH = 2000;

    public function authorize(): bool
    {
        return true; // propriété vérifiée dans le controller (visiteur porteur du cookie)
    }

    public function rules(): array
    {
        return [
            'name'  => ['required', 'string', 'max:60'],
            'query' => ['nullable', 'string', 'max:'.self::MAX_QUERY_LENGTH],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Donnez un nom à cette recherche.',
            'name.max'      => 'Le nom ne doit pas dépasser 60 caractères.',
            'query.max'     => 'Cette recherche est trop longue pour être enregistrée.',
        ];
    }

    /** Nom nettoyé (les espaces de bord rendraient deux noms visuellement identiques distincts). */
    public function searchName(): string
    {
        return trim((string) $this->input('name'));
    }

    /**
     * Query string normalisée : paramètres inconnus retirés, valeurs vides écartées.
     *
     * ⚠️ Ré-encodée avec des crochets nus (`familles[]=x`) et non l'indexation de
     * `http_build_query` (`familles[0]=x`) : c'est la forme qu'émet Inertia et celle que
     * `URLSearchParams` relit côté front sans traitement particulier.
     */
    public function normalizedQuery(): string
    {
        parse_str(ltrim((string) $this->input('query', ''), '?'), $parsed);

        $pairs = [];

        foreach (self::ALLOWED_PARAMS as $key) {
            if (! array_key_exists($key, $parsed)) {
                continue;
            }

            foreach ((array) $parsed[$key] as $value) {
                if (! is_scalar($value)) {
                    continue; // tableau imbriqué bricolé à la main — rien à mémoriser
                }

                $value = trim((string) $value);

                if ($value === '') {
                    continue;
                }

                $suffix  = is_array($parsed[$key]) ? '[]' : '';
                $pairs[] = rawurlencode($key).$suffix.'='.rawurlencode($value);
            }
        }

        return implode('&', $pairs);
    }
}
