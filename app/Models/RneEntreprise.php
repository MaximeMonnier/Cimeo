<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Capital et opposition à la prospection d'un SIREN, d'après le RNE (ADR-015). Gardée par SIREN :
 * `company_id` est vide tant que l'entreprise n'existe pas, et après sa purge.
 */
class RneEntreprise extends Model
{
    protected $table = 'rne_entreprises';

    protected $fillable = [
        'siren',
        'company_id',
        'capital',
        'devise_capital',
        'opposition_prospection',
        'rne_source',
        'rne_maj_le',
        'rne_introuvable_le',
        'annuaire_essai_le',
    ];

    /**
     * @return BelongsTo<Company, $this>
     */
    public function entreprise(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id')->withTrashed();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'capital' => 'integer',
            'opposition_prospection' => 'boolean',
            'rne_maj_le' => 'datetime',
            'rne_introuvable_le' => 'datetime',
            'annuaire_essai_le' => 'datetime',
        ];
    }
}
