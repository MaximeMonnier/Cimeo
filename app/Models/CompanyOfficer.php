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
        'siren',
        'name',
        'personne_cle',
        'role',
        'role_code',
        'role_type',
        'appointment_date',
        'removal_date',
        'type',
        'nationality',
        'birth_date',
        'address',
        'is_active',
        'source',
        'dirigeants_source',
        'dirigeants_maj_le',
    ];

    protected $casts = [
        'appointment_date' => 'date',
        'removal_date' => 'date',
        'birth_date' => 'date',
        'is_active' => 'boolean',
        'dirigeants_maj_le' => 'datetime',
    ];

    /**
     * L'entreprise associée
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
