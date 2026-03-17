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
        // SCORING M&A — 00:00
        // ========================
        // Recalcule les scores M&A des nouvelles entreprises chaque nuit à minuit
        // (après tous les enrichissements de la veille)
        $schedule->command('scoring:calculate')
            ->daily()
            ->at('00:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping()
            ->onFailure(function () {
                \Log::error('🔴 scoring:calculate FAILED at ' . now());
            })
            ->onSuccess(function () {
                \Log::info('✅ scoring:calculate COMPLETED at ' . now());
            });

        // ========================
        // VALORISATION — 01:00
        // ========================
        // Calcule les valorisations des nouvelles cibles M&A à 1h du matin
        // (après le scoring de minuit)
        $schedule->command('valuation:calculate --only-targets')
            ->daily()
            ->at('01:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping()
            ->onFailure(function () {
                \Log::error('🔴 valuation:calculate FAILED at ' . now());
            })
            ->onSuccess(function () {
                \Log::info('✅ valuation:calculate COMPLETED at ' . now());
            });

        // ========================
        // PURGE SOFT-DELETES — 1er du mois à 02:00
        // ========================
        // Supprime définitivement les entreprises soft-deleted depuis plus de 90 jours
        $schedule->command('companies:purge --days=90')
            ->monthlyOn(1, '02:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping()
            ->onSuccess(function () {
                \Log::info('✅ companies:purge COMPLETED at ' . now());
            });

        // ========================
        // GÉOCODAGE ADRESSES — 03:00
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
        // ENRICHISSEMENT INPI — 04:00
        // ========================
        // Enrichit capital, dirigeant et bilans PDF via le RNE (INPI)
        // Quota : 10 000 appels/jour → max ~4 000 SIREN/jour (2 appels/SIREN)
        $schedule->command('companies:enrich-inpi --limit=4000')
            ->daily()
            ->at('04:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping(7200)
            ->onFailure(function () {
                \Log::error('🔴 companies:enrich-inpi FAILED at ' . now());
            })
            ->onSuccess(function () {
                \Log::info('✅ companies:enrich-inpi COMPLETED at ' . now());
            });

        // ========================
        // REPORT COUVERTURE — lundi 09:00
        // ========================
        $schedule->command('data:coverage-report')
            ->weekly()
            ->mondays()
            ->at('09:00')
            ->timezone('Europe/Paris')
            ->onSuccess(function () {
                \Log::info('📊 Data coverage report generated');
            });

        // ========================
        // SCAN BODACC — 11:00
        // ========================
        // Scanne les derniers 7 jours de procédures collectives chaque jour à 11h du matin
        $schedule->command('bodacc:scan --days=7')
            ->daily()
            ->at('11:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping()
            ->onFailure(function () {
                \Log::error('🔴 BODACC scan FAILED at ' . now());
            })
            ->onSuccess(function () {
                \Log::info('✅ BODACC scan COMPLETED at ' . now());
            });

        // ========================
        // ENRICHISSEMENT ANNUAIRE ENTREPRISES — 12:00
        // ========================
        // Enrichit adresse, effectifs et code NAF des nouvelles entreprises
        // (1h après le scan BODACC pour couvrir les nouvelles entrées)
        $schedule->command('enrich:annuaire')
            ->daily()
            ->at('12:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping(3600)
            ->onFailure(function () {
                \Log::error('🔴 enrich:annuaire FAILED at ' . now());
            })
            ->onSuccess(function () {
                \Log::info('✅ enrich:annuaire COMPLETED at ' . now());
            });

        // ========================
        // TIMELINE PROCÉDURES — 13:00 (ProcedureTimelineService)
        // ========================
        // Parse les annonces BODACC en base pour reconstituer la timeline de procédure.
        // Commande : enrich:boamp (nom conservé pour compat cron — pas d'appel API BOAMP)
        $schedule->command('enrich:boamp')
            ->daily()
            ->at('13:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping(3600)
            ->onFailure(function () {
                \Log::error('🔴 enrich:boamp FAILED at ' . now());
            })
            ->onSuccess(function () {
                \Log::info('✅ enrich:boamp COMPLETED at ' . now());
            });

        // ========================
        // ENRICHISSEMENT BODACC CESSIONS (MODULE CESSIONS) — 14:00
        // ========================
        // Enrichit via SIRENE les enregistrements du scan BODACC cessions de l'année en cours
        $schedule->command('bodacc:enrich-sirene --year=' . date('Y'))
            ->daily()
            ->at('14:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping(3600)
            ->onFailure(function () {
                \Log::error('🔴 bodacc:enrich-sirene FAILED at ' . now());
            })
            ->onSuccess(function () {
                \Log::info('✅ bodacc:enrich-sirene COMPLETED at ' . now());
            });

        // ========================
        // NETTOYAGE CACHE — toutes les heures
        // ========================
        $schedule->command('cache:prune-stale-tags')
            ->hourly()
            ->runInBackground();

        // ========================
        // HEALTH CHECK — toutes les 5 minutes
        // ========================
        $schedule->call(function () {
            $total = \App\Models\Company::count();
            $targets = \App\Models\Company::where('is_target', true)->count();

            \Log::debug("📈 Health check: {$total} companies, {$targets} targets");
        })
            ->everyFiveMinutes()
            ->runInBackground();
    }
}
