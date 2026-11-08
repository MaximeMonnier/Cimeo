<?php

namespace Tests\Support\Provenance;

use Illuminate\Database\Eloquent\Model;

final class LigneHistoriqueEssai extends Model
{
    public $timestamps = false;

    protected $table = 'historique_essai';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'effectif' => 'integer',
            'debut_le' => 'datetime',
            'fin_le' => 'datetime',
        ];
    }
}
