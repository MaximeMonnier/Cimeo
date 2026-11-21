<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Unité légale gardée, lue dans `StockUniteLegale` : table de transit du chargement mensuel,
 * vidée au début et à la fin (ADR-013).
 *
 * @see \App\Domaines\Identite\Ecriture\StockEntreprisesActives
 */
class SireneUniteStage extends Model
{
    protected $table = 'sirene_unites_stage';

    protected $primaryKey = 'siren';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];
}
