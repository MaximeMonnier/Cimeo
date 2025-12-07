<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\LegifranceService;
use Illuminate\Console\Command;

class EnrichFromLegifranceCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'enrich:legifrance
                            {--limit= : Nombre maximum d\'entreprises à enrichir}
                            {--siren= : SIREN spécifique à enrichir}
                            {--force : Forcer le ré-enrichissement même si déjà fait}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Enrichit les raisons de difficultés depuis les jugements (via BODACC)';

    /**
     * Execute the console command.
     */
    public function handle(LegifranceService $service): int
    {
        $this->info('🔍 Démarrage de l\'extraction des raisons de difficultés');

        // Déterminer quelles entreprises enrichir
        $query = Company::query()->whereHas('annonces'); // Uniquement celles avec annonces

        if ($siren = $this->option('siren')) {
            $query->where('siren', $siren);
            $this->info("Enrichissement du SIREN : {$siren}");
        } else {
            if (!$this->option('force')) {
                // Exclure les entreprises déjà enrichies
                $query->whereDoesntHave('enrichmentLogs', function ($q) {
                    $q->where('source_type', 'legifrance')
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

        // Statistiques des raisons détectées
        $this->newLine();
        $reasonsCount = \App\Models\DifficultyReason::whereIn('company_id', $companies->pluck('id'))
            ->selectRaw('reason, COUNT(*) as count')
            ->groupBy('reason')
            ->get();

        if ($reasonsCount->isNotEmpty()) {
            $this->info('🎯 Raisons de difficultés détectées :');
            $this->table(
                ['Raison', 'Nombre'],
                $reasonsCount->map(fn($r) => [$r->reason, $r->count])->toArray()
            );
        }

        $this->newLine();
        $this->info('✅ Enrichissement terminé');

        return self::SUCCESS;
    }
}
