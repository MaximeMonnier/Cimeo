<?php

namespace App\Console\Commands;

use App\Services\RssWatcherService;
use Illuminate\Console\Command;

class ScrapeListingsCommand extends Command
{
    protected $signature = 'listings:scrape
                            {--source=all : Source à fetcher (transentreprise|all)}
                            {--dry-run : Affiche les annonces parsées sans écrire en BDD}';

    protected $description = 'Fetche les flux RSS de cession (Transentreprise…) et stocke les annonces dans listings';

    public function handle(RssWatcherService $service): int
    {
        set_time_limit(0);

        $source = (string) $this->option('source');
        $dryRun = (bool) $this->option('dry-run');

        $this->info('listings:scrape — source=' . $source . ($dryRun ? ' [DRY-RUN]' : ''));

        $availableSources = $service->availableSources();

        if ($source !== 'all' && ! in_array($source, $availableSources, true)) {
            $this->error("Source inconnue : {$source}. Disponibles : " . implode(', ', $availableSources));
            return Command::FAILURE;
        }

        $stats = $service->watch($source, $dryRun);

        $this->newLine();
        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['Annonces insérées',  $stats['inserted']],
                ['Annonces mises à jour', $stats['updated']],
                ['SIREN résolus (≥70%)', $stats['resolved']],
                ['Erreurs',            $stats['errors']],
            ]
        );

        if ($stats['errors'] > 0) {
            $this->warn("{$stats['errors']} erreur(s) — vérifier les logs Laravel.");
        }

        $this->info('Terminé.');

        return $stats['errors'] > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
