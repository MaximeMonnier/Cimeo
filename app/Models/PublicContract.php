<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un marché public d'un titulaire (`(uid, siren)`), reconstruit chaque semaine dans sa table
 * jumelle `public_contracts_chargement`, puis échangé avec elle (ADR-017).
 *
 * @see \App\Domaines\MarchesPublics\Ecriture\Marches
 */
class PublicContract extends Model
{
    public const TABLE_CHARGEMENT = 'public_contracts_chargement';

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
        'date_fin_estimee' => 'date',
        'montant' => 'decimal:2',
        'modification_id' => 'integer',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'siren', 'siren');
    }

    /**
     * Requête sur la table jumelle, que remplit l'import avant l'échange.
     *
     * @return Builder<self>
     */
    public static function chargement(): Builder
    {
        return (new self)->setTable(self::TABLE_CHARGEMENT)->newQuery();
    }
}
