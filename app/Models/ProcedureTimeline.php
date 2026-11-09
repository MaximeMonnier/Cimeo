<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProcedureTimeline extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'procedure_timeline';

    protected $fillable = [
        'company_id',
        'event_type',
        'event_date',
        'details',
        'source',
        'bodacc_announcement_id',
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

    /**
     * L'annonce du jugement, d'où se lisent tribunal et numéro
     */
    public function annonce(): BelongsTo
    {
        return $this->belongsTo(BodaccAnnouncement::class, 'bodacc_announcement_id');
    }
}
