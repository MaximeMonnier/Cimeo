<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Ancienne file d'attente du scan BODACC, que plus aucun code n'écrit depuis le lot 4 (ADR-012) :
 * le modèle ne sert plus qu'à la purge des lignes traitées par `model:prune`.
 *
 * @property int $id
 * @property int $scan_history_id
 * @property string $siren
 * @property string|null $keyword
 * @property string $status pending | processed | failed
 * @property int $attempts
 * @property string|null $error_message
 * @property \Carbon\Carbon|null $processed_at
 */
class BodaccSyncQueue extends Model
{
    use MassPrunable;

    protected $table = 'bodacc_sync_queue';

    protected $fillable = [
        'scan_history_id',
        'siren',
        'keyword',
        'status',
        'attempts',
        'error_message',
        'processed_at',
    ];

    protected $casts = [
        'processed_at' => 'datetime',
        'attempts' => 'integer',
    ];

    /**
     * Lignes supprimées par `model:prune` (planifié dans `bootstrap/app.php`) : les `processed`
     * trois mois après leur traitement. Les `failed` et `pending` restent (ADR-003).
     */
    public function prunable(): Builder
    {
        return static::where('status', 'processed')->where('processed_at', '<', now()->subMonths(3));
    }
}
