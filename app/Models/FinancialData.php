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
        'siren',
        'fiscal_year',
        'fiscal_year_end',
        'revenue',
        'gross_profit',
        'gross_result',
        'profit',
        'ebitda',
        'total_assets',
        'total_liabilities',
        'equity',
        'employees',
        'debt_ratio',
        'liquidity_ratio',
        'profitability_ratio',
        'solvency_ratio',
        'revenue_trend',
        'profit_trend',
        'source',
        'source_url',
        'compte_resultat_source',
        'compte_resultat_maj_le',
        'bilan_source',
        'bilan_maj_le',
        'revenue_source',
        'revenue_maj_le',
        'profit_source',
        'profit_maj_le',
        'total_assets_source',
        'total_assets_maj_le',
        'equity_source',
        'equity_maj_le',
    ];

    protected $casts = [
        'fiscal_year' => 'integer',
        'fiscal_year_end' => 'date',
        'revenue' => 'integer',
        'gross_profit' => 'integer',
        'gross_result' => 'integer',
        'profit' => 'integer',
        'ebitda' => 'integer',
        'total_assets' => 'integer',
        'total_liabilities' => 'integer',
        'equity' => 'integer',
        'employees' => 'integer',
        'debt_ratio' => 'decimal:2',
        'liquidity_ratio' => 'decimal:2',
        'profitability_ratio' => 'decimal:2',
        'solvency_ratio' => 'decimal:2',
        'revenue_trend' => 'decimal:2',
        'profit_trend' => 'decimal:2',
        'compte_resultat_maj_le' => 'datetime',
        'bilan_maj_le' => 'datetime',
        'revenue_maj_le' => 'datetime',
        'profit_maj_le' => 'datetime',
        'total_assets_maj_le' => 'datetime',
        'equity_maj_le' => 'datetime',
    ];

    /**
     * L'entreprise associée
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
