<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Stock des entreprises en activité publié par l'INSEE, reconstruit à chaque fichier mensuel
 * dans sa table jumelle `sirene_entreprises_chargement`, puis échangé avec elle (ADR-013).
 *
 * @see \App\Domaines\Identite\Ecriture\StockEntreprisesActives
 */
class SireneEntreprise extends Model
{
    public const TABLE_CHARGEMENT = 'sirene_entreprises_chargement';

    protected $table = 'sirene_entreprises';

    public $timestamps = false;

    protected $guarded = [];

    /**
     * Requête sur la table jumelle, que remplit le chargement avant l'échange.
     *
     * @return Builder<self>
     */
    public static function chargement(): Builder
    {
        return (new self)->setTable(self::TABLE_CHARGEMENT)->newQuery();
    }
}
