<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validation des filtres du Module « Entreprises actives ».
 */
class EntreprisesActivesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // auth gérée par le middleware de route
    }

    /**
     * Accepte la forme SCALAIRE d'un filtre multi-valeurs (`?famille=x` autant que `?famille[]=x`).
     *
     * ⚠️ Sans ça, la règle `array` rejetait `?famille=x` : l'utilisateur n'obtenait ni 0 résultat ni
     *    la liste entière mais un **302 vers la page précédente**, éjecté de l'écran. Les cinq autres
     *    pages qui filtrent par secteur acceptent le scalaire — un lien partagé ou un signet ancien
     *    ne marchait que sur celle-ci. `cleanArray()` castait déjà en tableau, seule la validation
     *    faisait obstacle.
     */
    protected function prepareForValidation(): void
    {
        $scalaires = [];

        foreach (['famille', 'departement', 'naf', 'categorie_entreprise'] as $cle) {
            $valeur = $this->input($cle);

            if ($valeur !== null && ! is_array($valeur)) {
                $scalaires[$cle] = [$valeur];
            }
        }

        if ($scalaires !== []) {
            $this->merge($scalaires);
        }
    }

    public function rules(): array
    {
        return [
            'search'                 => ['sometimes', 'nullable', 'string', 'max:255'],
            // Plafond mesuré, pas arbitraire : le coût de la pagination reste linéaire
            // jusqu'ici (page 1 000 = 25 ms, page 2 000 = 55 ms) puis explose
            // (page 10 000 = 3 449 ms — MySQL doit remonter 250 000 lignes pour en rendre 25).
            // Même valeur que `CessionEntreprisesRequest`. ⚠️ Doit rester alignée sur
            // `MAX_PAGE` dans `ModuleEntreprisesActives/Index.tsx`.
            'page'                   => ['sometimes', 'integer', 'min:1', 'max:2000'],
            'per_page'               => ['sometimes', 'integer', 'in:25,50,100'],
            'sort_by'                => ['sometimes', 'nullable', 'string', 'in:raison_sociale,date_creation,effectif_approx,ville,famille,forme_juridique'],
            'sort_dir'               => ['sometimes', 'in:asc,desc'],
            'famille'                => ['sometimes', 'array', 'max:25'],
            'famille.*'              => ['string', 'max:100'],
            'departement'            => ['sometimes', 'array', 'max:110'],
            'departement.*'          => ['string', 'max:3'],
            'naf'                    => ['sometimes', 'array', 'max:20'],
            'naf.*'                  => ['string', 'max:10'],
            // `NC` = « non renseignée » (→ `IS NULL`), sentinelle définie par
            // `SireneRepository::CATEGORIE_NON_RENSEIGNEE`. 37,9 % de la table n'a pas de
            // catégorie INSEE : sans cette valeur, ces lignes n'étaient atteignables par
            // aucune combinaison du filtre.
            'categorie_entreprise'   => ['sometimes', 'array', 'max:4'],
            'categorie_entreprise.*' => ['string', 'in:PME,ETI,GE,NC'],
            'effectif_min'           => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000'],
            'effectif_max'           => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000'],
            'creee_apres'            => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ];
    }

    /** Filtres normalisés, prêts pour le repository. */
    public function filters(): array
    {
        return [
            'search'               => $this->input('search'),
            'famille'              => app(\App\Services\NafService::class)->resolveFamilles($this->cleanArray('famille')),
            'departement'          => $this->cleanArray('departement'),
            'naf'                  => $this->cleanArray('naf'),
            'categorie_entreprise' => $this->cleanArray('categorie_entreprise'),
            'effectif_min'         => $this->input('effectif_min'),
            'effectif_max'         => $this->input('effectif_max'),
            'creee_apres'          => $this->input('creee_apres'),
            'sort_by'              => $this->input('sort_by', 'date_creation'),
            'sort_dir'             => $this->input('sort_dir', 'desc'),
        ];
    }

    /** Retire les entrées vides d'un filtre multi-valeurs. */
    private function cleanArray(string $key): array
    {
        return array_values(array_filter(
            array_map(fn ($v) => trim((string) $v), (array) $this->input($key, [])),
            fn ($v) => $v !== ''
        ));
    }
}
