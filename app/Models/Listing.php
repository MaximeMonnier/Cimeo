<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Une annonce de mise en vente d'entreprise, d'une source (`App\Domaines\MisesEnVente\Regles\SourcesAnnonces`) :
 * `siren` est celui que la résolution lui a rattaché, `is_active` dit si elle est encore en ligne,
 * `controle_le` quand sa page a été relue pour la dernière fois.
 *
 * @property int $id
 * @property string $source
 * @property string|null $external_id
 * @property string|null $url
 * @property string|null $commune
 * @property string|null $departement
 * @property string|null $motif_cession
 * @property string|null $siren
 * @property float|null $latitude
 * @property float|null $longitude
 * @property \Illuminate\Support\Carbon|null $geocoded_at
 * @property \Illuminate\Support\Carbon|null $controle_le
 * @property bool $is_active
 */
class Listing extends Model
{
    protected $table = 'listings';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
            'geocoded_at' => 'datetime',
            'controle_le' => 'datetime',
        ];
    }
}
