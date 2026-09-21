<?php

namespace App\Http\Requests;

use App\Repository\CessionsRepository;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validation des filtres communs pour les endpoints AnalyseSectorielleController.
 * Remplace les validate() inline dans chaque méthode du controller.
 */
class CessionAnalyseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // auth géré par middleware route
    }

    public function rules(): array
    {
        return [
            // Années dynamiques (0 = toutes) — surtout PAS une liste figée : le cron
            // `bodacc:scan-year <année courante>` alimente l'année en cours, qu'une liste
            // codée en dur rendrait invisible. Source de vérité : CessionsRepository.
            'year'        => ['nullable', 'integer', Rule::in(CessionsRepository::selectableYears())],
            // ⚠️ `apport` retiré (août 2026) : les apports de fonds ne sont pas des ventes et
            // sont exclus du périmètre côté repository. `indetermine` ajouté (catégorie BODACC
            // « Autre achat, apport, attribution », que la source ne tranche pas).
            'type_acte'   => ['nullable', 'string', 'in:vente,location_gerance,indetermine,'],
            'famille'     => ['nullable', 'string', 'max:100'],
            'departement' => ['nullable', 'string', 'max:3'],
            'date_min'    => ['nullable', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'date_max'    => ['nullable', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'cession_type'=> ['nullable', 'string', 'in:judiciaire,amiable'],
            'familles'    => ['sometimes', 'array', 'max:100'],
            'top'         => ['sometimes', 'integer', 'min:5', 'max:100'],
        ];
    }
}
