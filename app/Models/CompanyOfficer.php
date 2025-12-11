<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyOfficer extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'name',
        'role',
        'role_type',
        'appointment_date',
        'removal_date',
        'type',
        'nationality',
        'birth_date',
        'address',
        'is_active',
        'source',
        'source_url',
    ];

    protected $casts = [
        'appointment_date' => 'date',
        'removal_date' => 'date',
        'birth_date' => 'date',
        'is_active' => 'boolean',
    ];

    /**
     * L'entreprise associée
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
