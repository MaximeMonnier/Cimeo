<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Siège de chaque SIREN, lu dans `StockEtablissement` : table de transit du chargement mensuel,
 * vidée au début et à la fin (ADR-013).
 *
 * @see \App\Domaines\Identite\Ecriture\StockEntreprisesActives
 */
class SireneSiege extends Model
{
    protected $table = 'sirene_sieges';

    protected $primaryKey = 'siren';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];
}
