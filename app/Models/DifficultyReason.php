<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DifficultyReason extends Model
{
    use HasFactory;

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
