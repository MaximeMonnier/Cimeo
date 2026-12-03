<?php

namespace App\Console\Commands;

use App\DTO\Listing\ScrapedListingDto;
use App\Repository\ListingRepository;
use App\Services\SirenResolverService;
use Illuminate\Console\Command;

class ResolveListingSirensCommand extends Command
{
    protected $signature = 'listings:resolve-sirens
                            {--source=all : Source à traiter (jal|greffe|transentreprise|all)}
                            {--limit=200  : Nombre maximum de listings à traiter}
                            {--dry-run    : Simulation sans écriture BDD}';

    protected $description = 'Tente de résoudre les SIREN des listings sans SIREN via l\'Annuaire Entreprises';

    public function handle(ListingRepository $repository, SirenResolverService $resolveur): int
    {
        set_time_limit(0);

        $source = (string) $this->option('source');
        $limit = max(1, (int) $this->option('limit'));
        $dryRun = (bool) $this->option('dry-run');

        $validSources = ['jal', 'greffe', 'transentreprise', 'all'];

        if (! in_array($source, $validSources, true)) {
            $this->error("Source inconnue : {$source}. Disponibles : ".implode(', ', $validSources));

            return Command::FAILURE;
        }

        $this->info("listings:resolve-sirens — source={$source} limit={$limit}".($dryRun ? ' [DRY-RUN]' : ''));

        $listings = $repository->getUnresolved($source, $limit);
        $total = $listings->count();

        if ($total === 0) {
            $this->line('Aucun listing sans SIREN à traiter.');

            return Command::SUCCESS;
        }

        $this->line("→ {$total} listings à traiter…");

        $attempted = 0;
        $resolved = 0;
        $failed = 0;

        $bar = $this->output->createProgressBar($total);
        $bar->start();

        foreach ($listings as $row) {
            $dto = new ScrapedListingDto(
                source: $row->source,
                externalId: $row->external_id,
                url: $row->url,
                titre: $row->titre,
                secteurRaw: $row->secteur_raw,
                commune: $row->commune,
                departement: $row->departement,
                region: $row->region ?? null,
                caMin: null,
                caMax: null,
                prixDemande: null,
                motifCession: null,
                datePublication: $row->date_publication ?? now()->format('Y-m-d'),
            );

            $attempted++;

            if ($dryRun) {
                $nom = $dto->source === 'jal'
                    ? $dto->titre
                    : ($dto->secteurRaw ?? $dto->titre);
                $this->line(" [dry-run] {$nom} / {$dto->commune} ({$dto->departement})");
            } else {
                try {
                    if ($repository->tryResolveSiren($dto)) {
                        $resolved++;
                    } else {
                        $failed++;
                    }
                } catch (\Throwable $e) {
                    $failed++;
                }
            }

            $bar->advance();

            // Plus aucune annonce ne se résout après une panne : les suivantes attendent le prochain passage.
            if ($resolveur->panne() !== null) {
                break;
            }
        }

        $bar->finish();
        $this->newLine(2);

        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['Listings traités',   $attempted],
                ['SIREN résolus',      $resolved],
                ['Non résolus',        $failed],
                ['Taux de résolution', $attempted > 0 ? round($resolved / $attempted * 100, 1).'%' : '—'],
            ]
        );

        // Le score vendeur d'un SIREN résolu est recalculé par la nuit (`scores:calculer-vendeurs`), dont l'empreinte
        // porte les annonces actives (ADR-016).

        if ($resolveur->panne() !== null) {
            $this->error("Recherche d'entreprises en panne ({$resolveur->panne()->motif}) : arrêt après {$attempted} annonce(s).");

            return Command::FAILURE;
        }

        $this->info('Terminé.');

        return Command::SUCCESS;
    }
}
