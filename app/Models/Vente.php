<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Une vente d'entreprise prouvée par une publication : une ligne par preuve (ADR-016).
 *
 * @property int $id
 * @property string $siren
 * @property string $preuve `presse`, `tribunal` ou `fonds`
 * @property \Illuminate\Support\Carbon $vendue_le date de publication de la preuve
 * @property string $reference référence de la preuve
 */
class Vente extends Model
{
    public const PRESSE = 'presse';

    public const TRIBUNAL = 'tribunal';

    public const FONDS = 'fonds';

    protected $table = 'ventes';

    protected $fillable = ['siren', 'preuve', 'vendue_le', 'reference'];

    protected function casts(): array
    {
        return ['vendue_le' => 'date'];
    }
}
