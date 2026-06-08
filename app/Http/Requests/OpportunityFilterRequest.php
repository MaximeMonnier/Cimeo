<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class OpportunityFilterRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'score_min'       => 'sometimes|integer|min:0|max:100',
            'score_max'       => 'sometimes|integer|min:0|max:100',
            'level'           => 'sometimes|array|max:4',
            'level.*'         => 'in:excellent,good,medium,low',
            'naf_search'      => 'sometimes|string|max:10',
            'departments'     => 'sometimes|array|max:50',
            'departments.*'   => 'string|max:5',
            'effectifs_min'   => 'sometimes|integer|min:0',
            'effectifs_max'   => 'sometimes|integer|min:0',
            'health_status'   => 'sometimes|in:liquidation,judicial_recovery,collective_procedure,in_difficulty,healthy,unknown',
            'valuation_min'   => 'sometimes|integer|min:0',
            'valuation_max'   => 'sometimes|integer|min:0',
            'has_valuation'        => 'sometimes|in:true,false',
            'favorites_only'       => 'sometimes|in:true,false',
            'has_financial_data'   => 'sometimes|in:true,false',
            'has_public_contracts' => 'sometimes|in:true,false',
            'plan_cession_only'    => 'sometimes|in:true,false',
            'procedure_freshness'  => 'sometimes|in:3months,6months,1year',
            'search'               => 'sometimes|string|max:100',
            'sort_by'              => 'sometimes|in:score,valuation,name,effectifs,city,procedure_date',
            'sort_order'           => 'sometimes|in:asc,desc',
            'per_page'             => 'sometimes|integer|in:10,20,50,100',
            'page'                 => 'sometimes|integer|min:1',
        ];
    }
}
