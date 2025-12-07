<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinancialData extends Model
{
    use HasFactory;

    protected $table = 'financial_data';

    protected $fillable = [
        'company_id',
        'fiscal_year',
        'revenue',
        'profit',
        'ebitda',
        'total_assets',
        'total_liabilities',
        'equity',
        'cash',
        'debt',
        'debt_ratio',
        'liquidity_ratio',
        'profitability_margin',
        'revenue_trend',
        'profit_trend',
        'source',
        'last_updated',
    ];

    protected $casts = [
        'fiscal_year' => 'integer',
        'revenue' => 'integer',
        'profit' => 'integer',
        'ebitda' => 'integer',
        'total_assets' => 'integer',
        'total_liabilities' => 'integer',
        'equity' => 'integer',
        'cash' => 'integer',
        'debt' => 'integer',
        'debt_ratio' => 'decimal:2',
        'liquidity_ratio' => 'decimal:2',
        'profitability_margin' => 'decimal:2',
        'revenue_trend' => 'decimal:2',
        'profit_trend' => 'decimal:2',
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
