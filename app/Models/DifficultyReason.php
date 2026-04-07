<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class DifficultyReason extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'reason',
        'description',
        'confidence',
        'source_type',
        'source_excerpt',
        'detected_at',
    ];

    protected $casts = [
        'confidence' => 'decimal:2',
        'detected_at' => 'datetime',
    ];

    /**
     * L'entreprise associée
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
