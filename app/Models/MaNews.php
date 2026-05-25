<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaNews extends Model
{
    protected $table = 'ma_news';

    protected $fillable = [
        'source',
        'external_id',
        'url',
        'titre',
        'resume',
        'date_publication',
        'type_operation',
        'montant_euros',
        'acheteur',
        'cible',
        'ville',
        'is_relevant',
        'entreprises_raw',
        'siren',
        'siren_confidence',
        'siren_resolved_at',
        'claude_processed',
        'fetched_at',
    ];

    protected $casts = [
        'date_publication'  => 'date',
        'is_relevant'       => 'boolean',
        'claude_processed'  => 'boolean',
        'montant_euros'     => 'integer',
        'siren_confidence'  => 'integer',
        'siren_resolved_at' => 'datetime',
        'fetched_at'        => 'datetime',
    ];
}
