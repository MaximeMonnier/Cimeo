<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Offre de reprise relevée sur Actify, une ligne par fiche (#585) ; écrite par
 * `App\Domaines\Procedures\Ecriture\OffresReprise` seul.
 *
 * @property int $id
 * @property string $adresse adresse de la fiche
 * @property string|null $reference
 * @property string $titre
 * @property string|null $statut « En commercialisation », « En negociation »…, tel qu'écrit
 * @property \Illuminate\Support\Carbon|null $publiee_le
 * @property \Illuminate\Support\Carbon|null $offres_avant_le date limite de dépôt des offres
 * @property string|null $chiffre_affaires tranche, telle qu'écrite
 * @property string|null $effectif tranche, telle qu'écrite
 * @property string|null $code_postal
 * @property string|null $commune
 * @property string|null $siren entreprise rattachée, vide si aucune ne l'est sûrement
 * @property string|null $rattachement méthode du rattachement (`RattachementOffre`)
 * @property \Illuminate\Support\Carbon $modifiee_le dernière modification annoncée par le plan de site
 * @property \Illuminate\Support\Carbon $lue_le
 */
class OffreReprise extends Model
{
    protected $table = 'offres_reprise';

    public $timestamps = false;

    protected $fillable = [
        'adresse',
        'reference',
        'titre',
        'statut',
        'publiee_le',
        'offres_avant_le',
        'chiffre_affaires',
        'effectif',
        'code_postal',
        'commune',
        'siren',
        'rattachement',
        'modifiee_le',
        'lue_le',
    ];

    protected function casts(): array
    {
        return [
            'publiee_le' => 'date',
            'offres_avant_le' => 'date',
            'modifiee_le' => 'datetime',
            'lue_le' => 'datetime',
        ];
    }
}
