<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OpportunityScore extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'score',
        'level',
        'confidence',
        'criteria_details',
        'recommendation',
        'empreinte',
        'calculated_at',
    ];

    protected $casts = [
        'criteria_details' => 'array',
        'calculated_at' => 'datetime',
    ];

    /**
     * Relation avec l'entreprise
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Scope pour filtrer par niveau
     */
    public function scopeByLevel($query, string $level)
    {
        return $query->where('level', $level);
    }

    /**
     * Scope pour filtrer par score minimum
     */
    public function scopeMinScore($query, int $minScore)
    {
        return $query->where('score', '>=', $minScore);
    }

    /**
     * Retourne le label du niveau en français
     */
    public function getLevelLabelAttribute(): string
    {
        return match ($this->level) {
            'excellent' => 'Opportunité Excellente',
            'good' => 'Bonne Opportunité',
            'medium' => 'Opportunité Moyenne',
            'low' => 'Opportunité Faible',
            default => 'Non évalué',
        };
    }

    /**
     * Retourne le label de confiance en français
     */
    public function getConfidenceLabelAttribute(): string
    {
        return match ($this->confidence) {
            'high' => 'Élevée',
            'medium' => 'Moyenne',
            'low' => 'Faible',
            default => 'Inconnue',
        };
    }
}
