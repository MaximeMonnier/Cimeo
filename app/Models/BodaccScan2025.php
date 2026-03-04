<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Modèle pour les enregistrements BODACC scan de l'année 2025.
 * Applique automatiquement WHERE scan_year = 2025 via un global scope,
 * ce qui garantit la rétrocompatibilité de tous les controllers existants
 * après la migration vers la table unifiée bodacc_scan multi-années.
 */
class BodaccScan2025 extends Model
{
    protected $table = 'bodacc_scan';

    protected $fillable = [
        'scan_year',
        'siren',
        'raison_sociale',
        'type_annonce',
        'sous_type',
        'date_publication',
        'numero_annonce',
        'tribunal',
        'code_naf',
        'tranche_effectif',
        'adresse_siege',
        'code_postal',
        'forme_juridique',
        'date_creation_entreprise',
        'bodacc_raw',
        'sirene_raw',
        'source',
        'enriched_at',
    ];

    protected $casts = [
        'date_publication' => 'date',
        'date_creation_entreprise' => 'date',
        'bodacc_raw' => 'array',
        'sirene_raw' => 'array',
        'enriched_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope('scan_year_2025', function (Builder $builder) {
            $builder->where('scan_year', 2025);
        });

        static::creating(function (self $model) {
            $model->scan_year ??= 2025;
        });
    }
}
