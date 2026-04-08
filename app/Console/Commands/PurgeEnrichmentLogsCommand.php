<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PurgeEnrichmentLogsCommand extends Command
{
    protected $signature = 'logs:purge
                            {--days=30 : Ne purger que les logs plus vieux que N jours}
                            {--execute : Confirmer la suppression (sans cette option, mode dry-run)}';

    protected $description = 'Purge les enrichment_logs anciens en gardant le dernier log par (company_id, source_type)';

    public function handle(): int
    {
        $days    = (int) $this->option('days');
        $execute = $this->option('execute');

        if ($days <= 0) {
            $this->error('L\'option --days doit être un entier strictement positif.');
            return Command::FAILURE;
        }

        // Compte les lignes qui seraient supprimées
        $count = DB::select("
            SELECT COUNT(*) as cnt
            FROM enrichment_logs el
            INNER JOIN (
                SELECT source_type, company_id, MAX(id) as max_id
                FROM enrichment_logs
                GROUP BY source_type, company_id
            ) latest
                ON el.source_type = latest.source_type
               AND el.company_id  = latest.company_id
               AND el.id < latest.max_id
            WHERE el.created_at < DATE_SUB(NOW(), INTERVAL ? DAY)
        ", [$days]);

        $toDelete = (int) ($count[0]->cnt ?? 0);

        if ($toDelete === 0) {
            $this->info("Aucun log à purger (critères : > {$days} jours, non-dernier par (company_id, source_type)).");
            return Command::SUCCESS;
        }

        $this->info("Lignes éligibles à la suppression : {$toDelete}");

        if (! $execute) {
            $this->warn('Mode dry-run. Ajoutez --execute pour confirmer la suppression.');
            return Command::SUCCESS;
        }

        DB::statement("
            DELETE el FROM enrichment_logs el
            INNER JOIN (
                SELECT source_type, company_id, MAX(id) as max_id
                FROM enrichment_logs
                GROUP BY source_type, company_id
            ) latest
                ON el.source_type = latest.source_type
               AND el.company_id  = latest.company_id
               AND el.id < latest.max_id
            WHERE el.created_at < DATE_SUB(NOW(), INTERVAL ? DAY)
        ", [$days]);

        $this->info("✅ {$toDelete} lignes supprimées.");

        return Command::SUCCESS;
    }
}
