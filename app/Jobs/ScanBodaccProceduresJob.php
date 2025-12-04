<?php

namespace App\Jobs;

use App\Services\Bodacc\BodaccScanner;
use App\Services\Company\CompanySynchronizer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class ScanBodaccProceduresJob implements ShouldQueue
{
    use Queueable;

    /**
     * Nombre de jours à scanner
     */
    public int $days;

    /**
     * Create a new job instance.
     */
    public function __construct(int $days = 7)
    {
        $this->days = $days;
    }

    /**
     * Execute the job.
     */
    public function handle(
        BodaccScanner $scanner,
        CompanySynchronizer $synchronizer
    ): void {
        Log::info("🔍 Début du scan BODACC des {$this->days} derniers jours");

        // 1. Scanner les procédures collectives récentes
        $sirens = $scanner->scanRecentProcedures($this->days);

        Log::info("📊 {$sirens->count()} SIREN détectés avec procédures");

        // 2. Synchroniser chaque entreprise détectée
        $synced = 0;
        $errors = 0;

        foreach ($sirens as $siren) {
            try {
                $synchronizer->sync($siren);
                $synced++;

                Log::info("✅ Entreprise synchronisée: {$siren}");
            } catch (\Exception $e) {
                $errors++;
                Log::error("❌ Erreur sync {$siren}: " . $e->getMessage());
            }
        }

        Log::info("✨ Scan terminé: {$synced} synchronisées, {$errors} erreurs");
    }
}
