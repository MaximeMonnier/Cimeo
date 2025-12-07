<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProcedureTimeline extends Model
{
    use HasFactory;

    protected $table = 'procedure_timeline';

    protected $fillable = [
        'company_id',
        'event_type',
        'event_date',
        'description',
        'court_name',
        'case_number',
        'source',
    ];

    protected $casts = [
        'event_date' => 'date',
    ];

    /**
     * L'entreprise associée
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
