<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\PappersService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class EnrichTopOpportunities extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'opportunities:enrich
                            {--limit=500 : Number of top companies to enrich}
                            {--min-score=60 : Minimum opportunity score}
                            {--delay=500 : Delay between API calls in milliseconds}
                            {--force : Re-enrich companies already enriched by Pappers}
                            {--skip-closed : Skip closed/inactive companies}
                            {--dry-run : Show companies that would be enriched without actually enriching}
                            {--resume : Reprendre depuis la dernière interruption (lit storage/app/enrich_progress.txt)}';

    private const PROGRESS_FILE = 'enrich_progress.txt';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Enrich top opportunity companies with Pappers data';

    protected PappersService $pappersService;

    public function __construct(PappersService $pappersService)
    {
        parent::__construct();
        $this->pappersService = $pappersService;
    }

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $limit = (int) $this->option('limit');
        $minScore = (int) $this->option('min-score');
        $delay = (int) $this->option('delay');
        $force = $this->option('force');
        $skipClosed = $this->option('skip-closed');
        $dryRun = $this->option('dry-run');
        $resume = $this->option('resume');

        $this->info("🎯 Enrichissement Pappers des Top {$limit} Opportunités (score >= {$minScore})");
        $this->newLine();

        // Reprise depuis progression sauvegardée
        $processedSirens = [];
        if ($resume && Storage::exists(self::PROGRESS_FILE)) {
            $processedSirens = array_filter(explode("\n", trim(Storage::get(self::PROGRESS_FILE))));
            $this->info("⏩ Reprise : " . count($processedSirens) . " SIRENs déjà traités ignorés.");
        }

        // Récupérer les top entreprises par score
        $query = Company::query()
            ->whereHas('opportunityScore', function($q) use ($minScore) {
                $q->where('score', '>=', $minScore);
            })
            ->with('opportunityScore');

        // Filtrer les entreprises fermées si demandé
        if ($skipClosed) {
            $query->where(function($q) {
                $q->where('status', 'active')
                  ->orWhereNull('status');
            });
        }

        // Filtrer les entreprises déjà enrichies par Pappers (sauf si --force)
        if (!$force) {
            $query->whereDoesntHave('officers', function($q) {
                $q->where('source', 'pappers');
            });
        }

        // Exclure les SIRENs déjà traités lors d'une reprise
        if (!empty($processedSirens)) {
            $query->whereNotIn('companies.siren', $processedSirens);
        }

        $companies = $query
            ->join('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
            ->orderBy('opportunity_scores.score', 'desc')
            ->select('companies.*')
            ->limit($limit)
            ->get();

        if ($companies->isEmpty()) {
            $this->error("❌ Aucune entreprise trouvée avec un score >= {$minScore}");
            if (!$force) {
                $this->warn("💡 Astuce: Utilisez --force pour ré-enrichir les entreprises déjà enrichies");
            }
            return 1;
        }

        // Compter combien ont déjà été enrichies
        $alreadyEnriched = Company::query()
            ->whereHas('opportunityScore', function($q) use ($minScore) {
                $q->where('score', '>=', $minScore);
            })
            ->whereHas('officers', function($q) {
                $q->where('source', 'pappers');
            })
            ->count();

        $this->info("✅ {$companies->count()} entreprises sélectionnées pour enrichissement");

        // Afficher les statistiques
        if ($alreadyEnriched > 0) {
            $this->info("📊 {$alreadyEnriched} entreprises déjà enrichies (ignorées)");
        }
        if ($skipClosed) {
            $this->info("🔒 Entreprises fermées ignorées");
        }
        if ($force) {
            $this->warn("⚠️  Mode --force activé : ré-enrichissement des entreprises déjà enrichies");
        }

        // Estimation des crédits
        $estimatedCredits = $companies->count();
        $estimatedCost = $estimatedCredits * 0.10; // ~0.10€ par requête en moyenne
        $this->newLine();
        $this->info("💰 Estimation:");
        $this->info("   Crédits Pappers: ~{$estimatedCredits}");
        $this->info("   Coût estimé: ~" . number_format($estimatedCost, 2) . "€");
        $this->info("   Durée estimée: ~" . round($companies->count() * ($delay / 1000 + 0.66)) . "s");
        $this->newLine();

        // Afficher un échantillon
        $this->table(
            ['#', 'SIREN', 'Nom', 'Score', 'Niveau'],
            $companies->take(10)->map(function($company, $index) {
                return [
                    $index + 1,
                    $company->siren,
                    substr($company->name, 0, 40),
                    $company->opportunityScore->score,
                    $company->opportunityScore->level_label,
                ];
            })
        );

        if ($companies->count() > 10) {
            $this->info("... et " . ($companies->count() - 10) . " autres entreprises");
        }

        $this->newLine();

        // Dry run mode
        if ($dryRun) {
            $this->warn("🔍 Mode DRY-RUN activé - Aucune donnée ne sera enrichie");
            return 0;
        }

        // Confirmation
        if (!$this->confirm("Voulez-vous continuer avec l'enrichissement ?", true)) {
            $this->warn("❌ Enrichissement annulé");
            return 0;
        }

        $this->newLine();

        // Progression
        $progressBar = $this->output->createProgressBar($companies->count());
        $progressBar->setFormat(' %current%/%max% [%bar%] %percent:3s%% - %message%');
        $progressBar->setMessage('Démarrage...');
        $progressBar->start();

        // Stats
        $stats = [
            'total' => $companies->count(),
            'success' => 0,
            'failed' => 0,
            'errors' => [],
        ];

        $startTime = microtime(true);

        // Enrichissement
        $chunks = $companies->chunk(200);
        $totalProcessed = 0;
        $totalCompanies = $companies->count();

        foreach ($chunks as $chunkIndex => $chunk) {
            // Reconnecter la BDD entre chaque chunk pour éviter les timeouts sur les longs batches
            if ($chunkIndex > 0) {
                DB::reconnect();
            }

            foreach ($chunk as $company) {
                $progressBar->setMessage("Enrichissement de {$company->name}");
                $totalProcessed++;

                try {
                    $success = $this->pappersService->enrichCompany($company);

                    if ($success) {
                        $stats['success']++;
                    } else {
                        $stats['failed']++;
                        $stats['errors'][] = [
                            'siren' => $company->siren,
                            'name' => $company->name,
                            'error' => 'Enrichment failed',
                        ];
                    }

                    // Sauvegarder la progression (permet --resume si interruption)
                    Storage::append(self::PROGRESS_FILE, $company->siren);

                    $progressBar->advance();

                    // Respect du délai entre les requêtes (sauf dernier)
                    if ($totalProcessed < $totalCompanies) {
                        usleep($delay * 1000);
                    }
                } catch (\Throwable $e) {
                    $stats['failed']++;
                    $stats['errors'][] = [
                        'siren' => $company->siren,
                        'name' => $company->name,
                        'error' => $e->getMessage(),
                    ];
                    Storage::append(self::PROGRESS_FILE, $company->siren);
                    $progressBar->advance();
                }
            }
        }

        $progressBar->finish();
        $this->newLine(2);

        // Supprimer le fichier de progression — enrichissement terminé avec succès
        if (Storage::exists(self::PROGRESS_FILE)) {
            Storage::delete(self::PROGRESS_FILE);
        }

        // Durée totale
        $duration = round(microtime(true) - $startTime, 2);
        $avgPerCompany = round($duration / $companies->count(), 2);

        // Résultats
        $this->info("📊 Résultats de l'enrichissement:");
        $this->info("   ✅ Succès: {$stats['success']} / {$stats['total']}");
        $this->info("   ❌ Échecs: {$stats['failed']} / {$stats['total']}");
        $this->info("   ⏱️  Durée totale: {$duration}s ({$avgPerCompany}s par entreprise)");

        // Afficher les erreurs si présentes
        if (!empty($stats['errors'])) {
            $this->newLine();
            $this->warn("⚠️  Erreurs rencontrées:");
            $this->table(
                ['SIREN', 'Nom', 'Erreur'],
                collect($stats['errors'])->take(10)->map(function($error) {
                    return [
                        $error['siren'],
                        substr($error['name'], 0, 30),
                        substr($error['error'], 0, 50),
                    ];
                })
            );

            if (count($stats['errors']) > 10) {
                $this->info("... et " . (count($stats['errors']) - 10) . " autres erreurs");
            }
        }

        $this->newLine();
        $this->info("✅ Enrichissement terminé!");

        return 0;
    }
}
