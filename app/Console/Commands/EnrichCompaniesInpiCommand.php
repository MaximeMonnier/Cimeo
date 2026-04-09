<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\InpiEnrichmentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Enrichit la table companies avec les données INPI (RNE).
 *
 * Cible les entreprises is_target=true (opportunités M&A).
 * Met à jour : capital, forme_juridique_inpi, nb_etablissements,
 *              nb_representants, inpi_has_bilans_pdf, inpi_raw.
 * Crée/met à jour un CompanyOfficer source='inpi' pour le dirigeant principal.
 *
 * Quota INPI : 10 000 appels/jour (2 appels/SIREN = ~4 000 SIREN/jour max)
 *
 * Usage :
 *   php artisan companies:enrich-inpi
 *   php artisan companies:enrich-inpi --limit=4000
 *   php artisan companies:enrich-inpi --offset=4000 --limit=4000
 *   php artisan companies:enrich-inpi --force
 *   php artisan companies:enrich-inpi --dry-run
 */
class EnrichCompaniesInpiCommand extends Command
{
    protected $signature = 'companies:enrich-inpi
                            {--offset=0     : Point de départ dans la liste des entreprises non enrichies}
                            {--limit=999999 : Nombre maximum d\'entreprises à traiter}
                            {--force        : Re-enrichit même si inpi_enriched_at est déjà renseigné}
                            {--older-than=  : Re-enrichit les companies dont inpi_enriched_at est plus vieux que N jours}
                            {--dry-run      : Affiche les données sans écrire en base}
                            {--all          : Traite toutes les companies (pas seulement is_target=true)}';

    protected $description = 'Enrichit les entreprises M&A (companies) avec les données INPI (capital, dirigeant, bilans PDF)';

    private const RATE_LIMIT_MS    = 300;
    private const CHECKPOINT_EVERY = 500;

    public function handle(InpiEnrichmentService $service): int
    {
        $offset   = max(0, (int) $this->option('offset'));
        $limit    = max(1, (int) $this->option('limit'));
        $force    = (bool) $this->option('force');
        $olderThan = $this->option('older-than') !== null ? max(1, (int) $this->option('older-than')) : null;
        $dryRun   = (bool) $this->option('dry-run');
        $all      = (bool) $this->option('all');

        if ($dryRun) {
            $this->info('[DRY-RUN] Aucune écriture en base.');
        }

        // --- Requête de départ ---
        $query = Company::query()
            ->whereNotNull('siren')
            ->whereRaw('LENGTH(siren) = 9')
            ->orderBy('id');

        if (!$all) {
            $query->where('is_target', true);
        }

        if ($olderThan !== null) {
            // Re-enrichit les companies enrichies il y a plus de N jours (ou jamais enrichies)
            $query->where(fn ($q) => $q
                ->whereNull('inpi_enriched_at')
                ->orWhere('inpi_enriched_at', '<', now()->subDays($olderThan))
            );
        } elseif (!$force) {
            $query->whereNull('inpi_enriched_at');
        }

        $total     = $query->count();
        $available = max(0, $total - $offset);
        $toProcess = min($limit, $available);

        $scope = $all ? 'toutes companies' : 'is_target=true';
        $this->info("Scope : {$scope} | Disponibles : {$total} | Offset : {$offset} | Traitement : {$toProcess}");

        if ($toProcess === 0) {
            $this->info('Rien à enrichir.');
            return self::SUCCESS;
        }

        // --- Barre de progression ---
        $bar = $this->output->createProgressBar($toProcess);
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% | %message%');
        $bar->setMessage('0 cap | 0 dir | 0 pdf | 0 err | 0 skip');
        $bar->start();

        // --- Compteurs ---
        $stats = [
            'processed' => 0,
            'capital'   => 0,
            'dirigeant' => 0,
            'bilans'    => 0,
            'errors'    => 0,
            'skipped'   => 0,
            'not_found' => 0,
        ];

        // --older-than implique force=true : le filtre SQL a déjà sélectionné les bonnes
        // companies, le service ne doit pas les re-skipper sur inpi_enriched_at
        $forceEnrich = $force || $olderThan !== null;

        $query->skip($offset)->take($limit)->chunk(100, function ($companies) use (
            $service, $forceEnrich, $dryRun, $bar, &$stats
        ) {
            foreach ($companies as $company) {
                $result = $service->enrichCompany($company, $forceEnrich, $dryRun);

                $stats['processed']++;

                if ($result['skipped']) {
                    $stats['skipped']++;
                } elseif ($result['not_found']) {
                    $stats['not_found']++;
                } else {
                    if ($result['capital'])    $stats['capital']++;
                    if ($result['dirigeant'])  $stats['dirigeant']++;
                    if ($result['bilans_pdf']) $stats['bilans']++;
                    if ($result['error'])      $stats['errors']++;
                }

                $bar->setMessage(
                    "{$stats['capital']} cap | {$stats['dirigeant']} dir | {$stats['bilans']} pdf"
                    . " | {$stats['errors']} err | {$stats['skipped']} skip"
                );
                $bar->advance();

                if ($stats['processed'] % self::CHECKPOINT_EVERY === 0) {
                    Log::info('INPI companies enrich checkpoint', array_merge($stats, [
                        'siren_courant' => $company->siren,
                    ]));
                }

                usleep(self::RATE_LIMIT_MS * 1000);
            }
        });

        $bar->finish();
        $this->newLine(2);

        // --- Récapitulatif ---
        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['Companies traitées',        $stats['processed']],
                ['Capital trouvé',            "<fg=green>{$stats['capital']}</>"],
                ['Dirigeant trouvé',          "<fg=green>{$stats['dirigeant']}</>"],
                ['Bilans PDF trouvés',         "<fg=green>{$stats['bilans']}</>"],
                ['Non trouvées (RNE)',         $stats['not_found']],
                ['Déjà enrichies (skippées)', $stats['skipped']],
                ['Erreurs',                   $stats['errors'] > 0 ? "<fg=red>{$stats['errors']}</>" : 0],
            ]
        );

        Log::info('INPI companies enrich terminé', $stats);

        $this->info('Enrichissement INPI companies terminé.');
        return self::SUCCESS;
    }
}
