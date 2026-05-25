<?php

namespace App\Console\Commands;

use App\Repository\ListingRepository;
use Illuminate\Console\Command;

class CleanupListingsCommand extends Command
{
    protected $signature = 'listings:cleanup
                            {--source=all : Source à vérifier (jal|greffe|transentreprise|all)}
                            {--limit=500  : Nombre maximum d\'URLs à vérifier}
                            {--dry-run    : Simulation sans écriture BDD}';

    protected $description = 'Vérifie la disponibilité des listings actifs (HTTP 404 → marquer inactif)';

    public function handle(ListingRepository $repository): int
    {
        set_time_limit(0);

        $source = (string) $this->option('source');
        $limit  = max(1, (int) $this->option('limit'));
        $dryRun = (bool) $this->option('dry-run');

        $validSources = ['jal', 'greffe', 'transentreprise', 'all'];

        if (! in_array($source, $validSources, true)) {
            $this->error("Source inconnue : {$source}. Disponibles : " . implode(', ', $validSources));
            return Command::FAILURE;
        }

        $this->info("listings:cleanup — source={$source} limit={$limit}" . ($dryRun ? ' [DRY-RUN]' : ''));

        $listings = $repository->getActiveUrls($source, $limit);
        $total    = $listings->count();

        if ($total === 0) {
            $this->line('Aucun listing actif à vérifier.');
            return Command::SUCCESS;
        }

        $this->line("→ {$total} URLs à vérifier…");

        $checked    = 0;
        $deactivated = 0;
        $errors     = 0;

        $bar = $this->output->createProgressBar($total);
        $bar->start();

        foreach ($listings as $row) {
            try {
                $statusCode = $this->getHttpStatus($row->url);
                $checked++;

                if ($statusCode === 404) {
                    if (!$dryRun) {
                        $repository->markInactive($row->source, $row->external_id);
                    } else {
                        $this->line(" [dry-run] 404 → {$row->url}");
                    }
                    $deactivated++;
                }
            } catch (\Throwable) {
                $errors++;
            }

            // Rate-limit : 500ms entre vérifications (politesse)
            usleep(500_000);
            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['URLs vérifiées',     $checked],
                ['Désactivées (404)',   $deactivated],
                ['Erreurs',             $errors],
            ]
        );

        $this->info('Terminé.');

        return Command::SUCCESS;
    }

    /**
     * Retourne le code HTTP d'une URL sans télécharger le body.
     */
    private function getHttpStatus(string $url): int
    {
        $ctx = stream_context_create([
            'http' => [
                'method'          => 'HEAD',
                'timeout'         => 10,
                'user_agent'      => 'M&A-Platform/1.0',
                'follow_location' => true,
                'max_redirects'   => 5,
                'ignore_errors'   => true,
            ],
        ]);

        $headers = @get_headers($url, false, $ctx);

        if (!$headers || empty($headers[0])) {
            return 0;
        }

        // Premier header : "HTTP/1.1 200 OK" ou "HTTP/2 404 Not Found"
        if (preg_match('#HTTP/\S+\s+(\d{3})#', $headers[0], $m)) {
            return (int) $m[1];
        }

        return 0;
    }
}
