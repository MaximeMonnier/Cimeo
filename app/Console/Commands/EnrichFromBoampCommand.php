<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\ProcedureTimelineService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class EnrichFromBoampCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'enrich:boamp
                            {--limit= : Nombre maximum d\'entreprises à enrichir}
                            {--siren= : SIREN spécifique à enrichir}
                            {--force : Forcer le ré-enrichissement même si déjà fait}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Enrichit la timeline des procédures depuis BODACC';

    /**
     * Execute the console command.
     */
    public function handle(ProcedureTimelineService $service): int
    {
        $this->info('📅 Démarrage de l\'extraction de la timeline des procédures');

        // Déterminer quelles entreprises enrichir
        $query = Company::query()
            ->whereHas('bodaccAnnouncements') // Uniquement celles avec annonces
            ->whereNotNull('siren')
            ->where('siren', '!=', ''); // Ignorer les SIREN vides

        if ($siren = $this->option('siren')) {
            $query->where('siren', $siren);
            $this->info("Enrichissement du SIREN : {$siren}");
        } else {
            if (!$this->option('force')) {
                // Exclure les entreprises déjà enrichies
                $query->whereDoesntHave('enrichmentLogs', function ($q) {
                    $q->where('source_type', 'boamp')
                      ->where('status', 'success');
                });
            }

            $this->info('Critères : ' . ($this->option('force') ? 'Toutes (force)' : 'Non enrichies uniquement'));
        }

        // Compter le total sans charger en mémoire
        $total = $query->count();

        // Appliquer la limite APRÈS le count si nécessaire
        if ($limit = $this->option('limit')) {
            $total = min($total, (int) $limit);
            $query->limit((int) $limit);
            $this->info("Limite : {$limit} entreprises");
        }

        if ($total === 0) {
            $this->info('✅ Aucune entreprise à enrichir');
            return self::SUCCESS;
        }

        $this->info("📊 {$total} entreprise(s) à enrichir");
        $this->newLine();

        // Barre de progression
        $bar = $this->output->createProgressBar($total);
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% %message%');
        $bar->setMessage('Démarrage...');
        $bar->start();

        $stats = [
            'success' => 0,
            'failed' => 0,
            'total' => $total,
        ];

        // Utiliser chunk() pour éviter les problèmes de mémoire
        try {
            $query->chunk(100, function ($companies) use ($service, $bar, &$stats) {
                DB::reconnect(); // Évite les timeouts MySQL sur les batchs longs
                foreach ($companies as $company) {
                    try {
                        $bar->setMessage("SIREN {$company->siren}");

                        if ($service->enrichCompany($company)) {
                            $stats['success']++;
                        } else {
                            $stats['failed']++;
                        }

                        $bar->advance();

                        // Pas de rate limit nécessaire (données locales)
                    } catch (\Exception $e) {
                        $this->error("Error processing SIREN {$company->siren}: " . $e->getMessage());
                        $stats['failed']++;
                        $bar->advance();
                    }
                }
            });
        } catch (\Exception $e) {
            $this->error("Fatal error during chunk processing: " . $e->getMessage());
            $this->error($e->getTraceAsString());
        }

        $bar->setMessage('Terminé');
        $bar->finish();
        $this->newLine(2);

        // Affichage des statistiques
        $this->info('📈 Résultats :');
        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['Total traité', $stats['total']],
                ['Succès', "<fg=green>{$stats['success']}</>"],
                ['Échecs', $stats['failed'] > 0 ? "<fg=red>{$stats['failed']}</>" : $stats['failed']],
                ['Taux de succès', round(($stats['success'] / $stats['total']) * 100, 2) . '%'],
            ]
        );

        $this->newLine();
        $this->info('✅ Enrichissement terminé');

        return self::SUCCESS;
    }
}
