<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BodaccScanJob extends Model
{
    protected $table = 'bodacc_scan_jobs';

    protected $fillable = [
        'scan_year',
        'type_annonce',
        'status',
        'last_page_processed',
        'total_records_found',
        'total_pages',
        'started_at',
        'completed_at',
        'error_message',
    ];

    protected $casts = [
        'scan_year' => 'integer',
        'last_page_processed' => 'integer',
        'total_records_found' => 'integer',
        'total_pages' => 'integer',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];
}
