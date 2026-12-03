<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Une annonce de mise en vente d'entreprise, d'une source (`jal`, `greffe`, plateformes) : `siren` est celui que la
 * résolution lui a rattaché, `is_active` dit si elle est encore en ligne.
 *
 * @property int $id
 * @property string $source
 * @property string|null $siren
 * @property bool $is_active
 */
class Listing extends Model
{
    protected $table = 'listings';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
