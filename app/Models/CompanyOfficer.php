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
        'full_name',
        'role',
        'role_type',
        'appointment_date',
        'removal_date',
        'is_active',
        'source',
    ];

    protected $casts = [
        'appointment_date' => 'date',
        'removal_date' => 'date',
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
