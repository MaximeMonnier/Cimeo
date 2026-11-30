<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dépôt des comptes annoncé au BODACC (famille `dpc`), une ligne par annonce (ADR-015). Donnée
 * publiée : aucune colonne de source ni de date de mise à jour.
 */
class DepotComptes extends Model
{
    protected $table = 'depots_comptes';

    protected $fillable = [
        'annonce_id',
        'siren',
        'company_id',
        'date_cloture',
        'type_depot',
        'confidentialite',
        'date_parution',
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
            'date_parution' => 'date',
        ];
    }
}
