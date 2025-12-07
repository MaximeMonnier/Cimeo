<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ValuationInput extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'fiscal_year',
        'sector_code',
        'sector_name',
        'ev_revenue_multiple',
        'ev_ebitda_multiple',
        'pe_ratio',
        'value_revenue_based',
        'value_ebitda_based',
        'value_net_income_based',
        'value_average',
        'calculation_method',
        'confidence',
        'source',
        'last_updated',
    ];

    protected $casts = [
        'fiscal_year' => 'integer',
        'ev_revenue_multiple' => 'decimal:2',
        'ev_ebitda_multiple' => 'decimal:2',
        'pe_ratio' => 'decimal:2',
        'value_revenue_based' => 'integer',
        'value_ebitda_based' => 'integer',
        'value_net_income_based' => 'integer',
        'value_average' => 'integer',
        'confidence' => 'decimal:2',
        'last_updated' => 'datetime',
    ];

    /**
     * L'entreprise associée
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
