<?php

namespace App\Console\Commands;

use App\Services\Bodacc\BodaccScanner;
use App\Services\Company\CompanySynchronizer;
use App\Models\Company;
use App\Models\ScanHistory;
use Illuminate\Console\Command;

class ScanBodaccCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'bodacc:scan
                            {--days=7 : Nombre de jours à scanner en arrière}
                            {--deep : Scan profond (30 jours) pour l\'initialisation}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Scanner BODACC pour détecter les entreprises en procédure collective';

    /**
     * Execute the console command.
     */
    public function handle(BodaccScanner $scanner, CompanySynchronizer $synchronizer)
    {
        $days = $this->option('deep') ? 30 : (int) $this->option('days');

        $this->info("🔍 Démarrage du scan BODACC sur les {$days} derniers jours...");
        $this->newLine();

        $startTime = microtime(true);

        // Créer un enregistrement d'historique
        $scanHistory = ScanHistory::create([
            'days_scanned' => $days,
            'sirens_detected' => 0,
            'companies_synced' => 0,
            'targets_identified' => 0,
            'errors' => 0,
            'duration' => 0,
            'status' => 'success',
            'started_at' => now(),
        ]);

        try {
            // 1. Scanner BODACC pour trouver les SIREN
            $this->info('📡 Scan BODACC en cours...');
            $sirens = $scanner->scanRecentProcedures($days);

            $scanHistory->update(['sirens_detected' => $sirens->count()]);

            $this->info("✅ {$sirens->count()} SIREN détectés avec des procédures collectives");
            $this->newLine();

            if ($sirens->isEmpty()) {
                $this->warn('Aucune entreprise détectée. Le scan est terminé.');
                $scanHistory->update([
                    'completed_at' => now(),
                    'duration' => round(microtime(true) - $startTime, 2),
                ]);
                return 0;
            }

            // 2. Synchroniser chaque entreprise avec barre de progression
            $this->info('🔄 Synchronisation des entreprises...');
            $progressBar = $this->output->createProgressBar($sirens->count());
            $progressBar->start();

            $synced = 0;
            $errors = 0;
            $targets = 0;

            foreach ($sirens as $siren) {
                try {
                    $company = $synchronizer->sync($siren);
                    $synced++;

                    if ($company->is_target) {
                        $targets++;
                    }
                } catch (\Exception $e) {
                    $errors++;
                    $this->newLine();
                    $this->error("❌ Erreur pour SIREN {$siren}: {$e->getMessage()}");
                }

                $progressBar->advance();
            }

            $progressBar->finish();
            $this->newLine(2);

            // 3. Mettre à jour l'historique
            $duration = round(microtime(true) - $startTime, 2);

            $scanHistory->update([
                'companies_synced' => $synced,
                'targets_identified' => $targets,
                'errors' => $errors,
                'duration' => $duration,
                'status' => $errors > 0 ? 'partial' : 'success',
                'completed_at' => now(),
            ]);

        } catch (\Exception $e) {
            // En cas d'erreur critique
            $scanHistory->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'duration' => round(microtime(true) - $startTime, 2),
                'completed_at' => now(),
            ]);

            $this->error("❌ Erreur critique: {$e->getMessage()}");
            return 1;
        }

        // 4. Afficher les statistiques finales
        $duration = $scanHistory->duration;

        $this->info('═══════════════════════════════════════════════');
        $this->info('📊 RÉSULTATS DU SCAN');
        $this->info('═══════════════════════════════════════════════');
        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['SIREN détectés', $sirens->count()],
                ['Entreprises synchronisées', $synced],
                ['Cibles identifiées', $targets],
                ['Erreurs', $errors],
                ['Durée', "{$duration}s"],
            ]
        );

        // 4. Statistiques globales de la base
        $this->newLine();
        $this->info('📈 STATISTIQUES GLOBALES');
        $this->info('═══════════════════════════════════════════════');

        $total = Company::count();
        $totalTargets = Company::where('is_target', true)->count();
        $liquidations = Company::where('health_status', 'liquidation')->count();
        $recoveries = Company::where('health_status', 'judicial_recovery')->count();

        $this->table(
            ['Statut', 'Nombre'],
            [
                ['Total entreprises', $total],
                ['Cibles identifiées', $totalTargets],
                ['Liquidations', $liquidations],
                ['Redressements', $recoveries],
            ]
        );

        $this->newLine();
        $this->info('✨ Scan terminé avec succès !');

        return 0;
    }
}
