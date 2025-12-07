<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\BoampService;
use Illuminate\Console\Command;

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
    public function handle(BoampService $service): int
    {
        $this->info('📅 Démarrage de l\'extraction de la timeline des procédures');

        // Déterminer quelles entreprises enrichir
        $query = Company::query()->whereHas('annonces'); // Uniquement celles avec annonces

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

            if ($limit = $this->option('limit')) {
                $query->limit((int) $limit);
                $this->info("Limite : {$limit} entreprises");
            }

            $this->info('Critères : ' . ($this->option('force') ? 'Toutes (force)' : 'Non enrichies uniquement'));
        }

        $companies = $query->get();
        $total = $companies->count();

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

        foreach ($companies as $company) {
            $bar->setMessage("SIREN {$company->siren}");

            if ($service->enrichCompany($company)) {
                $stats['success']++;
            } else {
                $stats['failed']++;
            }

            $bar->advance();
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

        // Statistiques des événements créés
        $this->newLine();
        $eventsCount = \App\Models\ProcedureTimeline::whereIn('company_id', $companies->pluck('id'))
            ->selectRaw('event_type, COUNT(*) as count')
            ->groupBy('event_type')
            ->get();

        if ($eventsCount->isNotEmpty()) {
            $this->info('📋 Événements de timeline créés :');
            $this->table(
                ['Type d\'événement', 'Nombre'],
                $eventsCount->map(fn($e) => [$e->event_type, $e->count])->toArray()
            );
        }

        $this->newLine();
        $this->info('✅ Enrichissement terminé');

        return self::SUCCESS;
    }
}
