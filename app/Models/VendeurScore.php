<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Le score vendeur d'un SIREN (ADR-016) : la note du barème, son niveau, sa confiance et le détail de chaque
 * signal. Écrit par `App\Domaines\Scores\Ecriture\Vendeurs`, et par l'ancien calcul jusqu'à la bascule (#576).
 *
 * @property int $id
 * @property string $siren
 * @property int $score
 * @property string $level
 * @property string $confidence
 * @property array<string, mixed> $details
 * @property string $recommendation
 * @property string|null $empreinte
 * @property \Illuminate\Support\Carbon $calculated_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class VendeurScore extends Model
{
    protected $table = 'vendeur_scores';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['details' => 'array', 'calculated_at' => 'datetime'];
    }
}
