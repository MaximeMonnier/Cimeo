<?php

namespace App\Http\Requests;

use App\Repository\CessionsRepository;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validation des paramètres de liste/filtres pour EntreprisesController.
 */
class CessionEntreprisesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // auth géré par middleware route
    }

    public function rules(): array
    {
        return [
            'search'        => ['sometimes', 'nullable', 'string', 'max:255'],
            'page'          => ['sometimes', 'integer', 'min:1', 'max:2000'],
            'per_page'      => ['sometimes', 'integer', 'in:25,50,100'],
            'sort_by'       => ['sometimes', 'nullable', 'string', 'in:date_signal,raison_sociale,type_signal,capital_social'],
            'sort_dir'      => ['sometimes', 'in:asc,desc'],
            // Années dynamiques (0 = toutes) — le cron `bodacc:scan-year <année courante>`
            // alimente l'année en cours ; une liste figée la rendrait invisible.
            'scan_year'     => ['sometimes', 'integer', Rule::in(CessionsRepository::selectableYears())],
            'type_annonce'  => ['sometimes', 'array', 'max:20'],
            'type_annonce.*'=> ['string', 'max:50'],
            'sous_type'     => ['sometimes', 'array', 'max:20'],
            'sous_type.*'   => ['string', 'max:50'],
            'date_min'      => ['sometimes', 'nullable', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'date_max'      => ['sometimes', 'nullable', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'code_postal'   => ['sometimes', 'nullable', 'string', 'max:5'],
            'code_naf'      => ['sometimes', 'nullable', 'string', 'max:10'],
            'tranche_effectif' => ['sometimes', 'nullable', 'string', 'max:10'],
            'has_inpi'      => ['sometimes', 'in:true,false,0,1'],
            'has_opportunity'=> ['sometimes', 'in:true,false,0,1'],
            'cession_type'  => ['sometimes', 'nullable', 'in:judiciaire,amiable'],
        ];
    }
}
