<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * File d'attente de synchronisation BODACC.
 *
 * Chaque enregistrement représente un SIREN découvert lors d'un scan BODACC,
 * en attente de synchronisation SIRENE. La table sert de buffer entre la
 * phase 1 (scan BODACC — I/O réseau) et la phase 2 (sync SIRENE — I/O réseau + BDD),
 * évitant d'accumuler tous les SIRENs en mémoire pour les gros volumes.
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

    public function scanHistory(): BelongsTo
    {
        return $this->belongsTo(ScanHistory::class);
    }

    // Scopes

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeForScan($query, int $scanHistoryId)
    {
        return $query->where('scan_history_id', $scanHistoryId);
    }
}
