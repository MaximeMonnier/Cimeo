<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Registre des annonces BODACC hors procédures, toutes années (ADR-012). Colonnes BODACC écrites
 * par `AnnoncesRegistre` (domaine des procédures) ; colonnes SIRENE par `IdentiteRegistre`
 * (domaine de l'identité, ADR-013), et encore par `BodaccScanService::enrichWithSirene()` tant que
 * l'ancien code de l'identité n'est pas retiré (lot 5).
 */
class BodaccScan extends Model
{
    use HasFactory;

    protected $table = 'bodacc_scan';

    protected $fillable = [
        'scan_year',
        'siren',
        'raison_sociale',
        'type_annonce',
        'sous_type',
        'date_publication',
        'annonce_id',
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
        'prix_cession',
        'siren_acheteur',
        'nom_acheteur',
        'categorie_vente',
    ];

    protected $casts = [
        'date_publication' => 'date',
        'date_creation_entreprise' => 'date',
        'bodacc_raw' => 'array',
        'sirene_raw' => 'array',
        'enriched_at' => 'datetime',
    ];
}
