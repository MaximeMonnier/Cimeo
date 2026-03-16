<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }

    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // ========================
        // SCAN BODACC
        // ========================
        // Scanne les derniers 7 jours de procédures collectives chaque jour à 11h du matin
        $schedule->command('bodacc:scan --days=7')
            ->daily()
            ->at('11:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping()
            ->onFailure(function () {
                \Log::error('🔴 BODACC scan FAILED at ' . now());
                // TODO: Envoyer alerte email ou Slack
            })
            ->onSuccess(function () {
                \Log::info('✅ BODACC scan COMPLETED at ' . now());
            });

        // ========================
        // ENRICHISSEMENT DONNÉES
        // ========================
        // Enrichit progressivement les entreprises avec données Pappers/Legifrance/etc
        // Lance à 4h du matin (1h après scan BODACC)
        $schedule->command('companies:enrich --batch-size=100')
            ->daily()
            ->at('04:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping(3600) // Évite les chevauchements de 1h max
            ->onFailure(function () {
                \Log::error('🔴 Data enrichment FAILED at ' . now());
            })
            ->onSuccess(function () {
                \Log::info('✅ Data enrichment COMPLETED at ' . now());
            });

        // ========================
        // REPORT COUVERTURE
        // ========================
        // Chaque lundi à 9h du matin
        $schedule->command('data:coverage-report')
            ->weekly()
            ->mondays()
            ->at('09:00')
            ->timezone('Europe/Paris')
            ->onSuccess(function () {
                \Log::info('📊 Data coverage report generated');
            });

        // ========================
        // GÉOCODAGE ADRESSES
        // ========================
        // Géocode les nouvelles adresses via l'API BAN chaque jour à 3h du matin
        $schedule->command('enrich:geocode --limit=500')
            ->daily()
            ->at('03:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping()
            ->onFailure(function () {
                \Log::error('🔴 BAN geocoding FAILED at ' . now());
            })
            ->onSuccess(function () {
                \Log::info('✅ BAN geocoding COMPLETED at ' . now());
            });

        // ========================
        // NETTOYAGE CACHE
        // ========================
        // Toutes les heures, nettoie les vieux caches
        $schedule->command('cache:prune-stale-tags')
            ->hourly()
            ->runInBackground();

        // ========================
        // PURGE SOFT-DELETES
        // ========================
        // Supprime définitivement les entreprises soft-deleted depuis plus de 90 jours, le 1er du mois à 2h
        $schedule->command('companies:purge --days=90')
            ->monthlyOn(1, '02:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping()
            ->onSuccess(function () {
                \Log::info('✅ companies:purge COMPLETED at ' . now());
            });

        // ========================
        // HEALTH CHECK
        // ========================
        // Vérifie la santé du système chaque 5 minutes
        $schedule->call(function () {
            $total = \App\Models\Company::count();
            $targets = \App\Models\Company::where('is_target', true)->count();

            \Log::debug("📈 Health check: {$total} companies, {$targets} targets");
        })
            ->everyFiveMinutes()
            ->runInBackground();
    }
}
