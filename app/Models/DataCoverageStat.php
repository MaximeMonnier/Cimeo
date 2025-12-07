<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DataCoverageStat extends Model
{
    use HasFactory;

    protected $fillable = [
        'total_companies',
        'pappers_count',
        'infogreffe_count',
        'legifrance_count',
        'boamp_count',
        'annuaire_count',
        'with_financials',
        'with_officers',
        'with_difficulties',
        'with_timeline',
        'with_valuation',
        'financial_coverage',
        'officer_coverage',
        'difficulty_coverage',
        'timeline_coverage',
        'valuation_coverage',
        'overall_coverage',
        'calculated_at',
    ];

    protected $casts = [
        'total_companies' => 'integer',
        'pappers_count' => 'integer',
        'infogreffe_count' => 'integer',
        'legifrance_count' => 'integer',
        'boamp_count' => 'integer',
        'annuaire_count' => 'integer',
        'with_financials' => 'integer',
        'with_officers' => 'integer',
        'with_difficulties' => 'integer',
        'with_timeline' => 'integer',
        'with_valuation' => 'integer',
        'financial_coverage' => 'decimal:2',
        'officer_coverage' => 'decimal:2',
        'difficulty_coverage' => 'decimal:2',
        'timeline_coverage' => 'decimal:2',
        'valuation_coverage' => 'decimal:2',
        'overall_coverage' => 'decimal:2',
        'calculated_at' => 'datetime',
    ];

    public $timestamps = false;
}
