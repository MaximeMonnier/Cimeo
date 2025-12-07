<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EnrichmentLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'source_type',
        'status',
        'records_added',
        'records_updated',
        'records_deleted',
        'error_message',
        'duration_ms',
    ];

    protected $casts = [
        'records_added' => 'integer',
        'records_updated' => 'integer',
        'records_deleted' => 'integer',
        'duration_ms' => 'integer',
        'created_at' => 'datetime',
    ];

    public $timestamps = false;

    /**
     * L'entreprise associée
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
