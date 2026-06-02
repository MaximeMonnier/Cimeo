<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Trace d'une exécution de cron (monitoring).
 *
 * @see \App\Listeners\RecordCronRun     écrit les enregistrements
 * @see \App\Console\Commands\CronDigestCommand   lit pour le récap quotidien
 */
class CronRun extends Model
{
    protected $fillable = [
        'command',
        'status',
        'runtime_ms',
        'ran_at',
    ];

    protected $casts = [
        'ran_at'     => 'datetime',
        'runtime_ms' => 'integer',
    ];
}
