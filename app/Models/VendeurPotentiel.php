<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Une ligne de `vendeur_potentiels` : les vendeurs et les sociétés de détention marquées `is_patrimonial`, une
 * ligne par SIREN, avec tout ce que les écrans lisent (ADR-016). Écrite par
 * `App\Domaines\Scores\Ecriture\Vendeurs` seul, dans la chaîne de nuit ; l'ancien `vendeur:rebuild-potentiels`, plus
 * planifié depuis la bascule (#576), sort en #577.
 *
 * @property int $id
 * @property string $siren
 * @property string|null $empreinte
 */
class VendeurPotentiel extends Model
{
    protected $table = 'vendeur_potentiels';

    public $timestamps = false;

    protected $guarded = [];
}
