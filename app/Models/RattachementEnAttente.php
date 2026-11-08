<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * SIREN sans entreprise, vu par un domaine du code réécrit.
 *
 * @see \App\Domaines\Commun\Rattachement\Rattachement
 */
class RattachementEnAttente extends Model
{
    protected $table = 'rattachements_en_attente';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'premiere_vue_le' => 'datetime',
            'derniere_vue_le' => 'datetime',
        ];
    }
}
