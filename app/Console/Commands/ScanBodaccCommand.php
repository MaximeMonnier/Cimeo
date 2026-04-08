<?php

namespace App\Console\Commands;

use App\Models\BodaccSyncQueue;
use App\Models\Company;
use App\Models\ScanHistory;
use App\Services\Bodacc\BodaccScanner;
use App\Services\Company\CompanySynchronizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ScanBodaccCommand extends Command
{
    protected $signature = 'bodacc:scan
                            {--days=7 : Nombre de jours à scanner en arrière}
                            {--deep : Scan profond (30 jours) pour l\'initialisation}
                            {--limit= : Limite le nombre d\'entreprises à synchroniser (utile pour tests)}';

    protected $description = 'Scanner BODACC pour détecter les entreprises en procédure collective';

    public function handle(BodaccScanner $scanner, CompanySynchronizer $synchronizer): int
    {
        set_time_limit(0);
        ini_set('memory_limit', '512M');

        $days = $this->option('deep') ? 30 : (int) $this->option('days');

        $this->info("🔍 Démarrage du scan BODACC sur les {$days} derniers jours...");
        $this->newLine();

        $startTime = microtime(true);

        $scanHistory = ScanHistory::create([
            'days_scanned'       => $days,
            'sirens_detected'    => 0,
            'companies_synced'   => 0,
            'targets_identified' => 0,
            'errors'             => 0,
            'duration'           => 0,
            'status'             => 'success',
            'started_at'         => now(),
        ]);

        try {
            // ── Phase 1 : scan BODACC → staging table (mémoire constante) ──────
            $this->info('📡 Phase 1 — Scan BODACC en cours...');

            $uniqueSirens = $scanner->scanAndQueue($days, $scanHistory->id);

            $scanHistory->update(['sirens_detected' => $uniqueSirens]);
            $this->info("✅ {$uniqueSirens} SIREN uniques détectés et mis en file d'attente");
            $this->newLine();

            if ($uniqueSirens === 0) {
                $this->warn('Aucune entreprise détectée. Le scan est terminé.');
                $scanHistory->update([
                    'completed_at' => now(),
                    'duration'     => round(microtime(true) - $startTime, 2),
                ]);
                return Command::SUCCESS;
            }

            // ── Phase 2 : synchronisation depuis la staging table ────────────
            $this->info('🔄 Phase 2 — Synchronisation des entreprises...');

            $query = BodaccSyncQueue::forScan($scanHistory->id)->pending();

            $limit = $this->option('limit');
            if ($limit) {
                $this->warn("⚠️ Limite appliquée : {$limit} entreprises sur {$uniqueSirens} seront synchronisées");
                $this->newLine();
            }

            $total = $limit ? min((int) $limit, $uniqueSirens) : $uniqueSirens;
            $this->info("⏱️ Temps estimé : ~" . round($total * 0.5 / 60, 1) . " minutes (avec délais API)");
            $this->newLine();

            $progressBar = $this->output->createProgressBar($total);
            $progressBar->start();

            $synced    = 0;
            $errors    = 0;
            $targets   = 0;
            $processed = 0;

            $chunkQuery = BodaccSyncQueue::forScan($scanHistory->id)->pending();
            if ($limit) {
                $chunkQuery->limit((int) $limit);
            }

            $chunkQuery->chunkById(50, function ($chunk) use (
                $synchronizer,
                $scanHistory,
                $startTime,
                $progressBar,
                &$synced,
                &$errors,
                &$targets,
                &$processed
            ) {
                // Reconnexion BDD au début de chaque chunk
                try {
                    DB::reconnect();
                } catch (\Throwable $e) {
                    Log::warning("Impossible de reconnecter à la BDD: " . $e->getMessage());
                }

                foreach ($chunk as $entry) {
                    $siren = $entry->siren;

                    try {
                        $company = $synchronizer->sync($siren);
                        $synced++;

                        if ($company->is_target) {
                            $targets++;
                        }

                        $entry->update([
                            'status'       => 'processed',
                            'attempts'     => $entry->attempts + 1,
                            'processed_at' => now(),
                        ]);

                        usleep(500000); // 500ms — rate limit SIRENE

                    } catch (\GuzzleHttp\Exception\ConnectException $e) {
                        $errors++;
                        $this->markFailed($entry, $e->getMessage());
                        Log::warning("⏱️ Timeout/Connexion pour SIREN {$siren}: " . $e->getMessage());
                        $this->newLine();
                        $this->warn("⏱️ Timeout sur SIREN {$siren}, on continue...");

                    } catch (\Throwable $e) {
                        if (str_contains($e->getMessage(), '429') || str_contains($e->getMessage(), 'Too Many Requests')) {
                            $this->newLine();
                            $this->warn("⏸️ Rate limit atteint, pause de 60 secondes...");
                            sleep(60);

                            try {
                                $company = $synchronizer->sync($siren);
                                $synced++;
                                if ($company->is_target) {
                                    $targets++;
                                }
                                $entry->update([
                                    'status'       => 'processed',
                                    'attempts'     => $entry->attempts + 1,
                                    'processed_at' => now(),
                                ]);
                            } catch (\Throwable $retryError) {
                                $errors++;
                                $this->markFailed($entry, $retryError->getMessage());
                                $this->newLine();
                                $this->error("❌ Erreur pour SIREN {$siren}: {$retryError->getMessage()}");
                                Log::error("Erreur retry SIREN {$siren}: " . $retryError->getMessage());
                            }
                        } else {
                            $errors++;
                            $this->markFailed($entry, $e->getMessage());
                            $this->newLine();
                            $this->error("❌ Erreur pour SIREN {$siren}: {$e->getMessage()}");
                            Log::error("Erreur SIREN {$siren}: " . $e->getMessage());
                        }
                    }

                    $progressBar->advance();
                    $processed++;

                    // Sauvegarder la progression tous les 10 items
                    if ($processed % 10 === 0) {
                        try {
                            $scanHistory->update([
                                'companies_synced'   => $synced,
                                'targets_identified' => $targets,
                                'errors'             => $errors,
                                'duration'           => round(microtime(true) - $startTime, 2),
                            ]);
                        } catch (\Throwable $e) {
                            Log::error("Erreur sauvegarde progression: " . $e->getMessage());
                        }
                    }
                }
            });

            $progressBar->finish();
            $this->newLine(2);

            $duration = round(microtime(true) - $startTime, 2);
            $scanHistory->update([
                'companies_synced'   => $synced,
                'targets_identified' => $targets,
                'errors'             => $errors,
                'duration'           => $duration,
                'status'             => $errors > 0 ? 'partial' : 'success',
                'completed_at'       => now(),
            ]);

        } catch (\Throwable $e) {
            $scanHistory->update([
                'status'        => 'failed',
                'error_message' => $e->getMessage(),
                'duration'      => round(microtime(true) - $startTime, 2),
                'completed_at'  => now(),
            ]);

            $this->error("❌ Erreur critique: {$e->getMessage()}");
            return Command::FAILURE;
        }

        // ── Résultats ────────────────────────────────────────────────────────
        $this->info('═══════════════════════════════════════════════');
        $this->info('📊 RÉSULTATS DU SCAN');
        $this->info('═══════════════════════════════════════════════');
        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['SIREN détectés (uniques)',   $scanHistory->sirens_detected],
                ['Entreprises synchronisées',  $scanHistory->companies_synced],
                ['Cibles identifiées',         $scanHistory->targets_identified],
                ['Erreurs',                    $scanHistory->errors],
                ['Durée',                      "{$scanHistory->duration}s"],
            ]
        );

        $this->newLine();
        $this->info('📈 STATISTIQUES GLOBALES');
        $this->info('═══════════════════════════════════════════════');

        $this->table(
            ['Statut', 'Nombre'],
            [
                ['Total entreprises',  Company::count()],
                ['Cibles identifiées', Company::where('is_target', true)->count()],
                ['Liquidations',       Company::where('health_status', 'liquidation')->count()],
                ['Redressements',      Company::where('health_status', 'judicial_recovery')->count()],
            ]
        );

        $this->newLine();
        $this->info('✨ Scan terminé avec succès !');

        return Command::SUCCESS;
    }

    private function markFailed(BodaccSyncQueue $entry, string $message): void
    {
        $entry->update([
            'status'        => 'failed',
            'attempts'      => $entry->attempts + 1,
            'error_message' => mb_substr($message, 0, 500),
            'processed_at'  => now(),
        ]);
    }
}
