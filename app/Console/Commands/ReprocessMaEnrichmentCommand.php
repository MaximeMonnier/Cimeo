<?php

namespace App\Console\Commands;

use App\Repository\MaNewsRepository;
use App\Services\MaNews\MaNewsExtractor;
use Illuminate\Console\Command;

/**
 * Commande one-shot pour rétro-alimenter les 3 champs Phase B (secteur, is_pme, pays_acheteur)
 * sur les articles `ma_news` déjà traités par Claude avant Phase B (secteur IS NULL).
 *
 * Coût estimé : ~0.001€/article → ~0.07€ pour ~68 articles.
 */
class ReprocessMaEnrichmentCommand extends Command
{
    protected $signature = 'ma:reprocess-enrichment
                            {--limit=100 : Nombre maximum d\'articles à ré-enrichir}
                            {--dry-run   : Affiche le nombre d\'articles sans appeler Claude}';

    protected $description = 'Ré-enrichit les articles ma_news (secteur, is_pme, pays_acheteur) traités avant Phase B';

    public function handle(MaNewsRepository $repository, MaNewsExtractor $extractor): int
    {
        set_time_limit(0);

        $dryRun = (bool) $this->option('dry-run');
        $limit  = max(1, (int) ($this->option('limit') ?? 100));

        $this->info("ma:reprocess-enrichment — limit={$limit}" . ($dryRun ? ' [DRY-RUN]' : ''));

        // Vérification ANTHROPIC_API_KEY si pas dry-run
        if (! $dryRun && ! config('services.anthropic.key')) {
            $this->error('ANTHROPIC_API_KEY non configurée. Définissez-la dans .env et relancez.');
            return Command::FAILURE;
        }

        // Récupère les articles concernés
        $articles = $repository->getProcessedWithoutEnrichment($limit);

        if ($articles->isEmpty()) {
            $this->info('✅ Aucun article à ré-enrichir (tous ont déjà secteur renseigné).');
            return Command::SUCCESS;
        }

        $this->line("→ {$articles->count()} article(s) à ré-enrichir.");

        if ($dryRun) {
            $this->warn('[DRY-RUN] Aucun appel Claude effectué.');
            return Command::SUCCESS;
        }

        // Conversion en tableau indexé pour pouvoir mapper index → id
        $articlesArray = $articles->values()->all();

        // Prépare le payload Claude (titre + resume uniquement)
        $claudeInput = array_map(fn ($row) => [
            'titre'  => (string) $row->titre,
            'resume' => (string) ($row->resume ?? ''),
        ], $articlesArray);

        $this->line("→ Appel Claude Haiku (batches de 10, 500ms entre batches)…");

        $results = $extractor->extractBatch($claudeInput);

        // Compteurs de résumé
        $traites       = 0;
        $avecSecteur   = 0;
        $avecIsPme     = 0;
        $avecPays      = 0;
        $erreurs       = 0;

        foreach ($articlesArray as $i => $row) {
            if (! isset($results[$i])) {
                $erreurs++;
                continue;
            }

            $r = $results[$i];

            try {
                $repository->updateEnrichmentOnly(
                    (int) $row->id,
                    $r['secteur'] ?? null,
                    isset($r['is_pme']) ? (bool) $r['is_pme'] : null,
                    $r['pays_acheteur'] ?? null,
                );

                $traites++;
                if (! empty($r['secteur']))      $avecSecteur++;
                if (isset($r['is_pme']))          $avecIsPme++;
                if (! empty($r['pays_acheteur'])) $avecPays++;

            } catch (\Exception $e) {
                $this->warn("Erreur sur l'article #{$row->id} : {$e->getMessage()}");
                $erreurs++;
            }
        }

        // Tableau de résumé
        $this->newLine();
        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['Articles traités',        $traites],
                ['Avec secteur',            $avecSecteur],
                ['Avec is_pme',             $avecIsPme],
                ['Avec pays_acheteur',      $avecPays],
                ['Erreurs',                 $erreurs],
            ]
        );

        if ($erreurs > 0) {
            $this->warn("{$erreurs} article(s) n'ont pas pu être mis à jour.");
        } else {
            $this->info('✅ Ré-enrichissement terminé sans erreur.');
        }

        return $erreurs > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
