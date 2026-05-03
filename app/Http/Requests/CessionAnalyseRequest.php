<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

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
            'year'        => ['nullable', 'integer', 'in:0,2022,2023,2024,2025'],
            'type_acte'   => ['nullable', 'string', 'in:vente,location_gerance,apport,'],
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
