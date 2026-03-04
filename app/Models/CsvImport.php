<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CsvImport extends Model
{
    protected $fillable = [
        'filename',
        'source',
        'status',
        'total_rows',
        'processed_rows',
        'skipped_rows',
        'error_rows',
        'error_details',
        'imported_at',
    ];

    protected $casts = [
        'imported_at'   => 'datetime',
        'total_rows'    => 'integer',
        'processed_rows'=> 'integer',
        'skipped_rows'  => 'integer',
        'error_rows'    => 'integer',
        'error_details' => 'array',
    ];

    public function rcsChanges()
    {
        return $this->hasMany(RcsChange2025::class, 'import_batch_id');
    }
}
