<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Supprime les entrées expirées de la table du store `database` : Laravel n'efface une entrée
 * expirée que si on la relit, les autres s'accumulent. Par lots, sur l'index `cache_expiration_index`.
 */
class PurgeExpiredCacheCommand extends Command
{
    private const LOT = 1000;

    protected $signature = 'cache:purge-expired
                            {--execute : Confirmer la suppression (sans cette option, mode dry-run)}';

    protected $description = 'Supprime par lots les entrées expirées de la table cache';

    public function handle(): int
    {
        $table = config('cache.stores.database.table');

        $toDelete = DB::table($table)->where('expiration', '<', time())->count();

        if ($toDelete === 0) {
            $this->info('Aucune entrée expirée à purger.');

            return Command::SUCCESS;
        }

        $this->info("Entrées expirées : {$toDelete}");

        if (! $this->option('execute')) {
            $this->warn('Mode dry-run. Ajoutez --execute pour confirmer la suppression.');

            return Command::SUCCESS;
        }

        $deleted = 0;

        do {
            $batch = DB::table($table)->where('expiration', '<', time())->limit(self::LOT)->delete();
            $deleted += $batch;
        } while ($batch === self::LOT);

        $this->info("✅ {$deleted} entrées supprimées.");

        return Command::SUCCESS;
    }
}
