<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\BodaccAnnouncement;

class Company extends Model
{
    protected $fillable = [
        'siren',
        'name',
        'activity',
        'category',
        'effectifs',
        'creation_date',
        'address',
        'status',
        'ape_label',
        'health_status',
        'procedure_date',
        'procedure_type',
        'is_target',
        'last_synced_at'
    ];

    protected $casts = [
        'creation_date' => 'date',
        'procedure_date' => 'date',
        'is_target' => 'boolean',
        'last_synced_at' => 'datetime',
    ];

    public function annonces()
    {
        return $this->hasMany(BodaccAnnouncement::class);
    }
}
