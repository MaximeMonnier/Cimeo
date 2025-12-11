<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\PappersService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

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
                            {--dry-run : Show companies that would be enriched without actually enriching}';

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
        $dryRun = $this->option('dry-run');

        $this->info("🎯 Enrichissement Pappers des Top {$limit} Opportunités (score >= {$minScore})");
        $this->newLine();

        // Récupérer les top entreprises par score
        $companies = Company::query()
            ->whereHas('opportunityScore', function($q) use ($minScore) {
                $q->where('score', '>=', $minScore);
            })
            ->with('opportunityScore')
            ->join('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
            ->orderBy('opportunity_scores.score', 'desc')
            ->select('companies.*')
            ->limit($limit)
            ->get();

        if ($companies->isEmpty()) {
            $this->error("❌ Aucune entreprise trouvée avec un score >= {$minScore}");
            return 1;
        }

        $this->info("✅ {$companies->count()} entreprises sélectionnées pour enrichissement");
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
        foreach ($companies as $index => $company) {
            $progressBar->setMessage("Enrichissement de {$company->name}");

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

                $progressBar->advance();

                // Respect du délai entre les requêtes
                if ($index < $companies->count() - 1) {
                    usleep($delay * 1000);
                }
            } catch (\Exception $e) {
                $stats['failed']++;
                $stats['errors'][] = [
                    'siren' => $company->siren,
                    'name' => $company->name,
                    'error' => $e->getMessage(),
                ];
                $progressBar->advance();
            }
        }

        $progressBar->finish();
        $this->newLine(2);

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
