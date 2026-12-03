<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Valorisation d'une entreprise
 *
 * @property int $id
 * @property int|null $company_id
 * @property string|null $siren
 * @property string|null $base
 * @property string|null $empreinte
 * @property int|null $valuation_min
 * @property int|null $valuation_median
 * @property int|null $valuation_max
 * @property string $confidence
 * @property array $methods_used
 * @property string|null $explanation
 * @property array|null $details
 * @property \Illuminate\Support\Carbon $calculated_at
 * @property \Illuminate\Support\Carbon $created_at
 * @property \Illuminate\Support\Carbon $updated_at
 * @property-read Company $company
 */
class CompanyValuation extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        // L'ancien `valuation:calculate`, qui tourne jusqu'à #576, n'écrit plus de ligne sans SIREN.
        static::saving(function (self $valorisation): void {
            if ($valorisation->siren === null && $valorisation->company_id !== null) {
                $valorisation->siren = Company::withTrashed()->whereKey($valorisation->company_id)->value('siren');
            }
        });
    }

    protected $fillable = [
        'company_id',
        'siren',
        'base',
        'empreinte',
        'valuation_min',
        'valuation_median',
        'valuation_max',
        'confidence',
        'methods_used',
        'explanation',
        'details',
        'calculated_at',
    ];

    protected $casts = [
        'valuation_min' => 'integer',
        'valuation_median' => 'integer',
        'valuation_max' => 'integer',
        'methods_used' => 'array',
        'details' => 'array',
        'calculated_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Relation avec Company
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Formate la valorisation médiane
     */
    public function getFormattedMedianAttribute(): string
    {
        return number_format($this->valuation_median, 0, ',', ' ').' €';
    }

    /**
     * Formate la fourchette de valorisation
     */
    public function getFormattedRangeAttribute(): string
    {
        return sprintf(
            '%s - %s - %s',
            number_format($this->valuation_min, 0, ',', ' ').' €',
            number_format($this->valuation_median, 0, ',', ' ').' €',
            number_format($this->valuation_max, 0, ',', ' ').' €'
        );
    }

    /**
     * Badge de confiance avec couleur
     */
    public function getConfidenceBadgeAttribute(): array
    {
        return match ($this->confidence) {
            'high' => ['label' => 'Élevée', 'color' => 'green'],
            'medium' => ['label' => 'Moyenne', 'color' => 'yellow'],
            'low' => ['label' => 'Faible', 'color' => 'red'],
            default => ['label' => 'Inconnue', 'color' => 'gray'],
        };
    }

    /**
     * Vérifie si la valorisation est récente (moins de 30 jours)
     */
    public function isRecent(): bool
    {
        return $this->calculated_at->isAfter(now()->subDays(30));
    }
}
