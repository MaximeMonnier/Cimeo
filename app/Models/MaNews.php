<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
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
        'secteur',
        'is_pme',
        'pays_acheteur',
        'is_relevant',
        'entreprises_raw',
        'siren',
        'siren_confidence',
        'siren_resolved_at',
        'siren_essai_le',
        'claude_processed',
        'analyse_essais',
        'lot_claude',
        'fetched_at',
    ];

    protected $casts = [
        'date_publication' => 'date',
        'is_relevant' => 'boolean',
        'is_pme' => 'boolean',
        'claude_processed' => 'boolean',
        'analyse_essais' => 'integer',
        'montant_euros' => 'integer',
        'siren_confidence' => 'integer',
        'siren_resolved_at' => 'datetime',
        'siren_essai_le' => 'datetime',
        'fetched_at' => 'datetime',
    ];

    /**
     * Les articles pertinents dont l'analyse a nommé une cible : seuls articles dont le SIREN se cherche.
     *
     * @param  Builder<MaNews>  $requete
     */
    public function scopeACibleNommee(Builder $requete): void
    {
        $requete->where('is_relevant', true)->where('cible', '<>', '');
    }
}
