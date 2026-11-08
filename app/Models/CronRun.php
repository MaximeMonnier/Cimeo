<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Trace d'une exécution de cron (monitoring). Statuts : `success`, `failed`, `ignored` (non lancée).
 *
 * @see \App\Listeners\RecordCronRun     écrit les enregistrements
 * @see \App\Console\Commands\CronDigestCommand   lit pour le récap quotidien
 */
class CronRun extends Model
{
    use MassPrunable;

    protected $fillable = [
        'command',
        'status',
        'runtime_ms',
        'ran_at',
        'traites',
        'echecs',
        'erreur',
    ];

    protected $casts = [
        'ran_at' => 'datetime',
        'runtime_ms' => 'integer',
        'traites' => 'integer',
        'echecs' => 'integer',
    ];

    /**
     * Journaux supprimés par `model:prune` (planifié dans `bootstrap/app.php`) au-delà de trois
     * mois ; `monitor:cron-digest` ne lit que les dernières 24 h.
     */
    public function prunable(): Builder
    {
        return static::where('ran_at', '<', now()->subMonths(3));
    }
}
