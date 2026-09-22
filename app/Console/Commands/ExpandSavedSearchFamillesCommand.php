<?php

namespace App\Console\Commands;

use App\Models\SavedSearch;
use App\Services\NafService;
use Illuminate\Console\Command;

/**
 * Réécrit les recherches enregistrées dont le filtre secteur porte un slug ÉCLATÉ depuis.
 *
 * ⚠️ Contrepartie obligatoire d'ADR-008 : un filtre ne s'étend plus vers les familles issues d'un
 *    slug encore vivant. Sans cette passe, une recherche « Restauration » d'avant l'éclatement de
 *    la division 56 cesserait du jour au lendemain de rendre la restauration rapide.
 *
 * ⚠️ `--before` est OBLIGATOIRE et vaut la date du déploiement : après lui, cocher « Restauration
 *    collective & traiteur » est un choix délibéré. Rejouée sans coupure, la commande rouvrirait
 *    des recherches que l'utilisateur a voulues étroites.
 */
class ExpandSavedSearchFamillesCommand extends Command
{
    protected $signature = 'saved-searches:expand-familles
                            {--before=  : Date de coupure YYYY-MM-DD (obligatoire) — seules les recherches créées AVANT sont réécrites}
                            {--dry-run  : Affiche les réécritures sans rien enregistrer}';

    protected $description = 'Traduit les filtres secteur des recherches enregistrées vers les familles issues des éclatements';

    public function handle(NafService $naf): int
    {
        $before = (string) $this->option('before');

        if ($before === '' || strtotime($before) === false) {
            $this->error('--before=YYYY-MM-DD est obligatoire (date du déploiement d\'ADR-008).');

            return Command::FAILURE;
        }

        $dryRun  = (bool) $this->option('dry-run');
        $touched = 0;
        $seen    = 0;

        SavedSearch::where('created_at', '<', $before)
            ->orderBy('id')
            ->chunkById(200, function ($searches) use ($naf, $dryRun, &$touched, &$seen) {
                foreach ($searches as $search) {
                    $seen++;
                    $rewritten = $this->rewrite((string) $search->query, $naf);

                    if ($rewritten === null) {
                        continue;
                    }

                    $touched++;
                    $this->line("  #{$search->id} « {$search->name} »");
                    $this->line("    avant : {$search->query}");
                    $this->line("    après : {$rewritten}");

                    if (! $dryRun) {
                        $search->update(['query' => $rewritten]);
                    }
                }
            });

        $this->info(($dryRun ? '[dry-run] ' : '')."{$touched} recherche(s) réécrite(s) sur {$seen} examinée(s).");

        return Command::SUCCESS;
    }

    /** Query string réécrite, ou null si le filtre secteur ne porte aucun slug éclaté. */
    private function rewrite(string $query, NafService $naf): ?string
    {
        parse_str(ltrim($query, '?'), $parsed);

        if (! array_key_exists('familles', $parsed)) {
            return null;
        }

        $avant = array_values(array_filter(array_map(
            fn ($v) => is_scalar($v) ? trim((string) $v) : '',
            (array) $parsed['familles'],
        ), fn ($v) => $v !== ''));

        $apres = [];
        foreach ($avant as $slug) {
            // ⚠️ `descendantsDe()` et non `expandFamille()` : c'est justement la filiation COMPLÈTE
            //    qu'il faut ici, y compris pour un slug qui a survécu au sens rétréci.
            array_push($apres, ...$naf->descendantsDe($slug));
        }
        $apres = array_values(array_unique($apres));

        if ($apres === $avant) {
            return null;
        }

        $parsed['familles'] = $apres;

        return $this->buildQuery($parsed);
    }

    /**
     * Recompose la query string en conservant l'ORDRE et les autres paramètres.
     *
     * ⚠️ Suffixe `[]` dès qu'un paramètre est multi-valeurs, jamais `[0]` : les deux formes
     *    circulent (le front émet `[]`, `fullUrl()` renvoie `[0]`) et c'est celle qu'écrit
     *    `SavedSearchRequest::normalizedQuery()`.
     */
    private function buildQuery(array $parsed): string
    {
        $pairs = [];

        foreach ($parsed as $key => $value) {
            $suffix = is_array($value) ? '[]' : '';

            foreach ((array) $value as $v) {
                if (! is_scalar($v)) {
                    continue;
                }
                $pairs[] = rawurlencode((string) $key).$suffix.'='.rawurlencode((string) $v);
            }
        }

        return implode('&', $pairs);
    }
}
