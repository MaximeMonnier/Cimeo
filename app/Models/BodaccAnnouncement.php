<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BodaccAnnouncement extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'external_id',
        'title',
        'content',
        'date',
        'announcement_type',
        'journal',
        'is_collective_procedure',
        'category',
        'siren',
        'annonce_id',
        'numero_annonce',
        'famille_avis',
        'nature_jugement',
        'date_jugement',
        'tribunal',
        'complement_jugement',
    ];

    protected $casts = [
        'date' => 'date',
        'date_jugement' => 'date',
        'is_collective_procedure' => 'boolean',
    ];
}
