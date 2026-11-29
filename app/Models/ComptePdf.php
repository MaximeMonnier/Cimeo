<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bilan au format PDF d'une cible, suivi de sa lecture (ADR-015) : `a_lire`, `lu`, `refuse` ou
 * `supprime`. Le fichier vit sur le disque `entreprises`.
 */
class ComptePdf extends Model
{
    protected $table = 'comptes_pdf';

    protected $fillable = [
        'siren',
        'company_id',
        'bilan_id',
        'date_cloture',
        'etat',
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
            'date_cloture' => 'date',
        ];
    }
}
