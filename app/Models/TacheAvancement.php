<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Où en est une tâche du code réécrit : dernière clé traitée ou dernier jour couvert.
 *
 * @see \App\Domaines\Commun\Taches\Tache
 */
class TacheAvancement extends Model
{
    protected $table = 'taches_avancement';

    protected $fillable = [
        'tache',
        'position',
    ];
}
