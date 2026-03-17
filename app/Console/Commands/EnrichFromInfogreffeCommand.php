<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\InfogreffeService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class EnrichFromInfogreffeCommand extends Command
{
    protected $signature = 'enrich:infogreffe
                            {--limit=500 : Nombre maximum d\'entreprises à enrichir}
                            {--min-score=40 : Score minimum (sur 100) pour être éligible}
                            {--force : Enrichir même les entreprises ayant déjà des données Pappers}';

    protected $description = 'Enrichit les données financières via l\'API Infogreffe Open Data (comptes annuels, gratuit)';

    public function handle(InfogreffeService $service): int
    {
        $limit    = (int) $this->option('limit');
        $minScore = (int) $this->option('min-score');
        $force    = (bool) $this->option('force');

        $this->info("Enrichissement Infogreffe — limit={$limit}, min-score={$minScore}" . ($force ? ', force' : ''));

        $query = Company::query()
            ->where('is_target', true)
            ->whereNotNull('siren')
            ->where('siren', '!=', '')
            ->whereHas('opportunityScore', function ($q) use ($minScore) {
                $q->where('score', '>=', $minScore);
            });

        if (!$force) {
            // Cibles sans financial_data, ou avec seulement source='infogreffe' (pas de Pappers)
            $query->whereDoesntHave('financialData', function ($q) {
                $q->where('source', 'pappers');
            });
        }

        $total = min($query->count(), $limit);

        if ($total === 0) {
            $this->info('Aucune entreprise à enrichir.');
            return self::SUCCESS;
        }

        $this->info("{$total} entreprise(s) à traiter.");

        $bar = $this->output->createProgressBar($total);
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% %message%');
        $bar->setMessage('Démarrage...');
        $bar->start();

        $stats = ['success' => 0, 'failed' => 0, 'total' => 0];

        $query->limit($limit)->chunk(100, function ($companies) use ($service, $bar, &$stats) {
            DB::reconnect();

            foreach ($companies as $company) {
                $bar->setMessage("SIREN {$company->siren}");

                if ($service->enrichCompany($company)) {
                    $stats['success']++;
                } else {
                    $stats['failed']++;
                }

                $stats['total']++;
                $bar->advance();

                usleep(1000000); // 1s entre requêtes
            }
        });

        $bar->setMessage('Terminé');
        $bar->finish();
        $this->newLine(2);

        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['Total traité', $stats['total']],
                ['Succès', "<fg=green>{$stats['success']}</>"],
                ['Échecs', $stats['failed'] > 0 ? "<fg=red>{$stats['failed']}</>" : $stats['failed']],
            ]
        );

        return self::SUCCESS;
    }
}
