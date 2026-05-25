<?php

namespace App\Console\Commands;

use App\Services\GreffeScraperService;
use App\Services\JalScraperService;
use App\Services\RssWatcherService;
use Illuminate\Console\Command;

class ScrapeListingsCommand extends Command
{
    protected $signature = 'listings:scrape
                            {--source=all : Source à fetcher (transentreprise|jal|greffe|all)}
                            {--dry-run : Affiche les annonces parsées sans écrire en BDD}';

    protected $description = 'Scrape les annonces de cession (Transentreprise RSS + JAL annonces-legales.fr + Greffes lelegaliste.fr) vers la table listings';

    public function handle(RssWatcherService $rssService, JalScraperService $jalService, GreffeScraperService $greffeService): int
    {
        set_time_limit(0);

        $source = (string) $this->option('source');
        $dryRun = (bool) $this->option('dry-run');

        $validSources = ['transentreprise', 'jal', 'greffe', 'all'];

        if (! in_array($source, $validSources, true)) {
            $this->error("Source inconnue : {$source}. Disponibles : " . implode(', ', $validSources));
            return Command::FAILURE;
        }

        $this->info('listings:scrape — source=' . $source . ($dryRun ? ' [DRY-RUN]' : ''));

        $totals = ['inserted' => 0, 'updated' => 0, 'resolved' => 0, 'errors' => 0];

        // ── Transentreprise RSS ──────────────────────────────────────────────
        if (in_array($source, ['transentreprise', 'all'], true)) {
            $this->line('→ Transentreprise RSS…');
            $stats = $rssService->watch('transentreprise', $dryRun);
            $this->printStats('Transentreprise', $stats);
            $this->mergeStats($totals, $stats);
        }

        // ── JAL annonces-legales.fr ──────────────────────────────────────────
        if (in_array($source, ['jal', 'all'], true)) {
            $this->line('→ JAL annonces-legales.fr…');
            $stats = $jalService->watch($dryRun);
            $this->printStats('JAL', $stats);
            $this->mergeStats($totals, $stats);
        }

        // ── Greffes lelegaliste.fr ───────────────────────────────────────────
        if (in_array($source, ['greffe', 'all'], true)) {
            $this->line('→ Greffes lelegaliste.fr…');
            $stats = $greffeService->watch($dryRun);
            $this->printStats('Greffe', $stats);
            $this->mergeStats($totals, $stats);
        }

        // ── Résumé global ─────────────────────────────────────────────────────
        if ($source === 'all') {
            $this->newLine();
            $this->line('<comment>── Totaux ──────────────────────</comment>');
            $this->table(
                ['Métrique', 'Valeur'],
                [
                    ['Annonces insérées',       $totals['inserted']],
                    ['Annonces mises à jour',   $totals['updated']],
                    ['SIREN résolus (≥70%)',    $totals['resolved']],
                    ['Erreurs',                 $totals['errors']],
                ]
            );
        }

        if ($totals['errors'] > 0) {
            $this->warn("{$totals['errors']} erreur(s) — vérifier les logs Laravel.");
        }

        $this->info('Terminé.');

        return $totals['errors'] > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    private function printStats(string $label, array $stats): void
    {
        $this->table(
            ['Métrique', 'Valeur'],
            [
                ["{$label} — insérées",    $stats['inserted']],
                ["{$label} — mises à jour", $stats['updated']],
                ["{$label} — SIREN résolus", $stats['resolved']],
                ["{$label} — erreurs",      $stats['errors']],
            ]
        );
    }

    private function mergeStats(array &$totals, array $stats): void
    {
        foreach (['inserted', 'updated', 'resolved', 'errors'] as $key) {
            $totals[$key] += $stats[$key];
        }
    }
}
