<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Recherche sauvegardée de la carte d'accueil — un jeu de filtres nommé, rattaché à un visiteur.
 *
 * `query` est une query string (`tabs[]=…&familles[]=…`), jamais une URL : voir la migration
 * `2026_08_14_000101_create_saved_searches_table`.
 */
class SavedSearch extends Model
{
    protected $fillable = [
        'session_id',
        'name',
        'query',
    ];
}
