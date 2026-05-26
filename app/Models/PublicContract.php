<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PublicContract extends Model
{
    protected $fillable = [
        'siren',
        'uid',
        'montant',
        'duree_mois',
        'date_notification',
        'date_fin_estimee',
        'objet',
        'acheteur_siret',
        'modification_id',
    ];

    protected $casts = [
        'date_notification' => 'date',
        'date_fin_estimee'  => 'date',
        'montant'           => 'decimal:2',
        'modification_id'   => 'integer',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'siren', 'siren');
    }
}
