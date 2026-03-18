<?php

namespace App\Console\Commands;

use App\Services\Bodacc\BodaccScanner;
use App\Services\Company\CompanySynchronizer;
use App\Models\Company;
use App\Models\ScanHistory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ScanBodaccCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'bodacc:scan
                            {--days=7 : Nombre de jours à scanner en arrière}
                            {--deep : Scan profond (30 jours) pour l\'initialisation}
                            {--limit= : Limite le nombre d\'entreprises à synchroniser (utile pour tests)}';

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
        // Augmenter les limites PHP pour permettre un long scan
        set_time_limit(0);              // Temps d'exécution illimité
        ini_set('memory_limit', '512M'); // Augmenter la limite mémoire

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

            // Appliquer la limite si spécifiée
            $limit = $this->option('limit');
            if ($limit) {
                $originalCount = $sirens->count();
                $sirens = $sirens->take((int) $limit);
                $this->warn("⚠️ Limite appliquée: {$limit} entreprises sur {$originalCount} seront synchronisées");
                $this->newLine();
            }

            // 2. Synchroniser chaque entreprise avec barre de progression
            $this->info('🔄 Synchronisation des entreprises...');
            $this->info("⏱️ Temps estimé: ~" . round($sirens->count() * 0.5 / 60, 1) . " minutes (avec délais API)");
            $this->newLine();
            $progressBar = $this->output->createProgressBar($sirens->count());
            $progressBar->start();

            $synced = 0;
            $errors = 0;
            $targets = 0;

            foreach ($sirens as $index => $siren) {
                try {
                    $company = $synchronizer->sync($siren);
                    $synced++;

                    if ($company->is_target) {
                        $targets++;
                    }

                    // Délai pour respecter le rate limit API SIRENE (500ms entre chaque)
                    usleep(500000); // 500ms = 0.5 seconde

                } catch (\GuzzleHttp\Exception\ConnectException $e) {
                    // Timeout ou erreur de connexion HTTP
                    $errors++;
                    Log::warning("⏱️ Timeout/Connexion pour SIREN {$siren}: " . $e->getMessage());
                    $this->newLine();
                    $this->warn("⏱️ Timeout sur SIREN {$siren}, on continue...");

                } catch (\Throwable $e) {
                    $errors++;

                    // Vérifier si c'est une erreur de rate limit
                    if (str_contains($e->getMessage(), '429') || str_contains($e->getMessage(), 'Too Many Requests')) {
                        $this->newLine();
                        $this->warn("⏸️ Rate limit atteint, pause de 60 secondes...");
                        sleep(60); // Pause de 1 minute

                        // Retry une fois
                        try {
                            $company = $synchronizer->sync($siren);
                            $synced++;
                            $errors--; // Annuler l'erreur

                            if ($company->is_target) {
                                $targets++;
                            }
                        } catch (\Throwable $retryError) {
                            $this->newLine();
                            $this->error("❌ Erreur pour SIREN {$siren}: {$retryError->getMessage()}");
                            Log::error("Erreur retry SIREN {$siren}: " . $retryError->getMessage());
                        }
                    } else {
                        $this->newLine();
                        $this->error("❌ Erreur pour SIREN {$siren}: {$e->getMessage()}");
                        Log::error("Erreur SIREN {$siren}: " . $e->getMessage());
                    }
                }

                $progressBar->advance();

                // Rafraîchir la connexion BDD tous les 50 entreprises
                if (($index + 1) % 50 === 0) {
                    try {
                        DB::reconnect();
                    } catch (\Exception $e) {
                        Log::warning("Impossible de reconnecter à la BDD: " . $e->getMessage());
                    }
                }

                // Sauvegarder la progression plus souvent (tous les 10 au lieu de 100)
                if (($index + 1) % 10 === 0) {
                    try {
                        $scanHistory->update([
                            'companies_synced' => $synced,
                            'targets_identified' => $targets,
                            'errors' => $errors,
                            'duration' => round(microtime(true) - $startTime, 2),
                        ]);
                    } catch (\Exception $e) {
                        Log::error("Erreur sauvegarde progression: " . $e->getMessage());
                    }
                }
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

        } catch (\Throwable $e) {
            // En cas d'erreur critique (Exception ou Error/TypeError)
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
