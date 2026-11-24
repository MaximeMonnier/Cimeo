<?php

namespace App\Console\Commands;

use App\Services\MaNews\MaNewsWatcherService;
use App\Services\SirenResolverService;
use Illuminate\Console\Command;

class WatchMaRssCommand extends Command
{
    protected $signature = 'ma:watch-rss
                            {--source=all : Source RSS (latribune|google_news_ma|google_news_opa|all)}
                            {--dry-run : Affiche les articles sans écrire en BDD}
                            {--skip-claude : Fetch RSS + persist sans appeler Claude (économise les tokens)}
                            {--limit= : Nombre max d\'articles à traiter par source}';

    protected $description = 'Agrège les flux RSS presse économique et extrait les entités M&A via Claude Haiku';

    public function handle(MaNewsWatcherService $service, SirenResolverService $resolveur): int
    {
        set_time_limit(0);

        $source = (string) $this->option('source');
        $dryRun = (bool) $this->option('dry-run');
        $skipClaude = (bool) $this->option('skip-claude');
        $limit = $this->option('limit') !== null ? (int) $this->option('limit') : null;

        $validSources = array_merge(['all'], $service->availableSources());

        if (! in_array($source, $validSources, true)) {
            $this->error("Source inconnue : {$source}. Disponibles : ".implode(', ', $validSources));

            return Command::FAILURE;
        }

        $flags = [];
        if ($dryRun) {
            $flags[] = 'DRY-RUN';
        }
        if ($skipClaude) {
            $flags[] = 'SKIP-CLAUDE';
        }
        if ($limit) {
            $flags[] = "LIMIT={$limit}";
        }

        $flagStr = $flags ? ' ['.implode(', ', $flags).']' : '';
        $this->info("ma:watch-rss — source={$source}{$flagStr}");

        if (! $skipClaude && ! $dryRun && ! config('services.anthropic.key')) {
            $this->warn('⚠️  ANTHROPIC_API_KEY non configurée — utilisation de --skip-claude automatique.');
            $skipClaude = true;
        }

        $this->line('→ Fetch + persist flux RSS…');
        $stats = $service->watch($source, $dryRun, $skipClaude, $limit);

        // Résumé
        $this->newLine();
        $this->line('<comment>── Résultats ──────────────────────</comment>');
        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['Articles insérés',          $stats['inserted']],
                ['Articles déjà présents',     $stats['updated']],
                ['Traités par Claude',         $stats['claude_processed']],
                ['SIREN résolus (≥70%)',       $stats['siren_resolved']],
                ['Erreurs',                    $stats['errors']],
            ]
        );

        if ($stats['errors'] > 0) {
            $this->warn("{$stats['errors']} erreur(s) — vérifier les logs Laravel.");
        }

        $this->info('Terminé.');

        if ($resolveur->panne() !== null) {
            $this->error("Recherche d'entreprises en panne ({$resolveur->panne()->motif}) : les articles traités ensuite restent sans SIREN.");

            return Command::FAILURE;
        }

        return $stats['errors'] > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
