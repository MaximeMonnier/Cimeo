<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Tranche d'effectif d'un SIREN du périmètre suivi, une ligne par valeur, ouverte tant que
 * `fin_le` est vide (ADR-015). Tenue par la pièce `Historique` (ADR-011).
 */
class HistoriqueTrancheEffectif extends Model
{
    public $timestamps = false;

    protected $table = 'historique_tranches_effectif';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'annee_effectif' => 'integer',
            'debut_le' => 'datetime',
            'fin_le' => 'datetime',
        ];
    }
}
