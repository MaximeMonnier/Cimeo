<?php

namespace App\Console\Commands;

use App\DTO\Listing\ScrapedListingDto;
use App\Repository\ListingRepository;
use App\Services\Scoring\VendeurScorer;
use App\Services\SirenResolverService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ResolveListingSirensCommand extends Command
{
    protected $signature = 'listings:resolve-sirens
                            {--source=all : Source à traiter (jal|greffe|transentreprise|all)}
                            {--limit=200  : Nombre maximum de listings à traiter}
                            {--dry-run    : Simulation sans écriture BDD}';

    protected $description = 'Tente de résoudre les SIREN des listings sans SIREN via l\'Annuaire Entreprises';

    public function handle(ListingRepository $repository, VendeurScorer $vendeurScorer, SirenResolverService $resolveur): int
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
        $resolvedSirens = []; // SIRENs nouvellement résolus dans cette session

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
                        // Récupérer le SIREN persisté pour le recalcul post-boucle
                        $siren = DB::table('listings')
                            ->where('source', $dto->source)
                            ->where('external_id', $dto->externalId)
                            ->value('siren');
                        if ($siren) {
                            $resolvedSirens[] = $siren;
                        }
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

        // Auto-recalcul des scores vendeur pour les SIRENs nouvellement résolus
        if (! $dryRun && ! empty($resolvedSirens)) {
            $this->info('Recalcul des scores vendeur pour les SIRENs nouvellement résolus…');
            $resolvedSirens = array_values(array_unique($resolvedSirens));
            $this->recalculateVendeurScores(array_slice($resolvedSirens, 0, 200), $vendeurScorer);
        }

        if ($resolveur->panne() !== null) {
            $this->error("Recherche d'entreprises en panne ({$resolveur->panne()->motif}) : arrêt après {$attempted} annonce(s).");

            return Command::FAILURE;
        }

        $this->info('Terminé.');

        return Command::SUCCESS;
    }

    /**
     * Recalcule les scores vendeur pour les SIRENs dont le listing vient d'être résolu.
     * Seuls les SIRENs présents dans bodacc_scan (signaux 24 mois) sont traités.
     * Max 200 recalculs par run — les autres seront couverts par le cron vendeur:calculate-scores (00h30).
     */
    private function recalculateVendeurScores(array $sirens, VendeurScorer $vendeurScorer): void
    {
        $scanYears = array_unique([date('Y'), date('Y') - 1, date('Y') - 2]);
        $thresholdDate = now()->subMonths(24)->toDateString();

        $vendeurData = DB::table('bodacc_scan AS m')
            ->leftJoin('companies AS c', function ($j) {
                $j->on('c.siren', '=', 'm.siren')->whereNull('c.deleted_at');
            })
            ->select([
                'm.siren',
                DB::raw('MAX(m.raison_sociale) AS raison_sociale'),
                DB::raw('MAX(m.code_naf) AS code_naf'),
                DB::raw('MAX(m.date_naissance_dirigeant) AS date_naissance_dirigeant'),
                DB::raw('MAX(m.date_creation_entreprise) AS date_creation_entreprise'),
                DB::raw('COUNT(DISTINCT m.id) AS nb_signaux'),
                DB::raw('MAX(m.date_publication) AS dernier_signal'),
                DB::raw('MAX(c.id) AS company_id'),
            ])
            ->whereIn('m.siren', $sirens)
            ->whereIn('m.scan_year', $scanYears)
            ->where('m.type_annonce', 'modification')
            ->whereDate('m.date_publication', '>=', $thresholdDate)
            ->whereNotNull('m.siren')
            ->where('m.siren', '!=', '')
            ->groupBy('m.siren')
            ->get();

        if ($vendeurData->isEmpty()) {
            $this->line('  → Aucun SIREN parmi les résolus n\'est un vendeur potentiel actif.');

            return;
        }

        $existingCreatedAtBySiren = DB::table('vendeur_scores')
            ->whereIn('siren', $vendeurData->pluck('siren'))
            ->pluck('created_at', 'siren');

        $recalculated = 0;

        foreach ($vendeurData as $row) {
            try {
                $score = $vendeurScorer->score((array) $row);
                $timestamp = now();
                DB::table('vendeur_scores')->updateOrInsert(
                    ['siren' => $row->siren],
                    [
                        'score' => $score->score,
                        'level' => $score->level,
                        'confidence' => $score->confidence,
                        'details' => json_encode($score->criteria, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE) ?: '{}',
                        'recommendation' => $score->recommendation,
                        'calculated_at' => $timestamp,
                        'updated_at' => $timestamp,
                        'created_at' => $existingCreatedAtBySiren->get($row->siren, $timestamp),
                    ]
                );
                $recalculated++;
            } catch (\Throwable $e) {
                $this->warn("  ⚠ Erreur recalcul score {$row->siren} : {$e->getMessage()}");
            }
        }

        $this->info("  → {$recalculated} score(s) vendeur recalculé(s) suite à résolution SIREN.");
    }
}
