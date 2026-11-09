<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BodaccAnnouncement extends Model
{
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
    ];

    protected $casts = [
        'date' => 'date',
        'is_collective_procedure' => 'boolean',
    ];
}
