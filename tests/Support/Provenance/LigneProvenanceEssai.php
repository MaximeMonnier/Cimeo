<?php

namespace Tests\Support\Provenance;

use Illuminate\Database\Eloquent\Model;

final class LigneProvenanceEssai extends Model
{
    public $timestamps = false;

    protected $table = 'provenance_essai';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'identite_maj_le' => 'datetime',
            'nom_maj_le' => 'datetime',
        ];
    }
}
