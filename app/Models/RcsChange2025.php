<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RcsChange2025 extends Model
{
    protected $table = 'rcs_changes_2025';

    protected $fillable = [
        'siren',
        'raison_sociale',
        'type_changement',
        'ancien_dirigeant',
        'nouveau_dirigeant',
        'date_changement',
        'date_depot_greffe',
        'greffe',
        'raw_data',
        'import_batch_id',
    ];

    protected $casts = [
        'date_changement' => 'date',
        'date_depot_greffe' => 'date',
        'raw_data' => 'array',
    ];

    public function csvImport()
    {
        return $this->belongsTo(CsvImport::class, 'import_batch_id');
    }
}
