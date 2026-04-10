<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanyValuation;
use App\Services\Valuation\ValuationCalculator;
use App\Support\CacheKeys;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CalculateValuationsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'valuation:calculate
                            {--limit= : Nombre d\'entreprises à valoriser (par défaut: toutes)}
                            {--only-targets : Valoriser uniquement les cibles M&A (is_target = true)}
                            {--force : Recalculer même si valorisation existante}
                            {--dry-run : Simulation sans sauvegarder}
                            {--min-score= : Score d\'opportunité minimum (nécessite --only-targets)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Calcule la valorisation automatique des entreprises';

    protected ValuationCalculator $calculator;

    /**
     * Execute the console command.
     */
    public function handle(ValuationCalculator $calculator)
    {
        $this->calculator = $calculator;

        $this->info('🚀 Démarrage du calcul de valorisation...');
        $this->newLine();

        // Build query
        $query = $this->buildQuery();

        // Stocker la limite séparément — chunk() est incompatible avec ->limit()
        $limit = $this->option('limit') ? (int) $this->option('limit') : null;

        $totalCompanies = (clone $query)->count();
        if ($limit !== null) {
            $totalCompanies = min($totalCompanies, $limit);
        }

        if ($totalCompanies === 0) {
            $this->warn('Aucune entreprise à valoriser.');
            return 0;
        }

        // Display summary
        $this->displaySummary($totalCompanies);

        if ($this->option('dry-run')) {
            $this->warn('⚠️  MODE DRY-RUN: Aucune donnée ne sera sauvegardée');
            $this->newLine();
        }

        // Confirmation (ignorée en mode non-interactif — crons)
        if ($this->input->isInteractive() && !$this->confirm('Continuer ?', true)) {
            $this->warn('Opération annulée.');
            return 0;
        }

        // Process companies
        $stats = $this->processCompanies($query, $totalCompanies, $limit);

        foreach (CacheKeys::ALL_SCORE_DEPENDENT as $key) {
            Cache::forget($key);
        }

        // Display results
        $this->displayResults($stats);

        return 0;
    }

    /**
     * Build query selon les options
     */
    protected function buildQuery()
    {
        $query = Company::query();

        // Filter: only targets
        if ($this->option('only-targets')) {
            $query->where('is_target', true);
        }

        // Filter: min score
        if ($minScore = $this->option('min-score')) {
            if (!$this->option('only-targets')) {
                $this->error('L\'option --min-score nécessite --only-targets');
                exit(1);
            }

            $query->whereHas('opportunityScore', function ($q) use ($minScore) {
                $q->where('score', '>=', $minScore);
            });
        }

        // Filter: skip already valued (unless --force)
        if (!$this->option('force')) {
            $query->doesntHave('valuation');
        }

        // Eager load relations
        $query->with(['financialData', 'difficultyReasons', 'opportunityScore']);

        return $query;
    }

    /**
     * Display summary avant traitement
     */
    protected function displaySummary(int $totalCompanies)
    {
        $this->info("📊 Résumé:");
        $this->table(
            ['Paramètre', 'Valeur'],
            [
                ['Entreprises à valoriser', number_format($totalCompanies, 0, ',', ' ')],
                ['Cibles uniquement', $this->option('only-targets') ? 'Oui' : 'Non'],
                ['Score minimum', $this->option('min-score') ?? 'N/A'],
                ['Forcer recalcul', $this->option('force') ? 'Oui' : 'Non'],
                ['Limite', $this->option('limit') ?? 'Aucune'],
                ['Mode', $this->option('dry-run') ? 'DRY-RUN' : 'Production'],
            ]
        );
        $this->newLine();
    }

    /**
     * Process companies avec barre de progression (chunk pour éviter OOM)
     */
    protected function processCompanies($query, int $total, ?int $limit = null)
    {
        $stats = [
            'total' => $total,
            'valued' => 0,
            'skipped' => 0,
            'errors' => 0,
            'by_confidence' => [
                'high' => 0,
                'medium' => 0,
                'low' => 0,
            ],
        ];

        $bar = $this->output->createProgressBar($total);
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% - %message%');
        $bar->setMessage('Démarrage...');
        $bar->start();

        $query->chunk(200, function ($companies) use (&$stats, $bar, $limit) {
            DB::reconnect();

            foreach ($companies as $company) {
                // Arrêter si la limite est atteinte
                if ($limit !== null && ($stats['valued'] + $stats['skipped'] + $stats['errors']) >= $limit) {
                    return false;
                }

                $bar->setMessage("Valorisation de {$company->name}");

                try {
                    if (!$this->calculator->canCalculate($company)) {
                        $stats['skipped']++;
                        $bar->advance();
                        continue;
                    }

                    $result = $this->calculator->calculate($company);

                    if (!$this->option('dry-run')) {
                        $company->valuation()->updateOrCreate(
                            ['company_id' => $company->id],
                            $result->toArray()
                        );
                    }

                    $stats['valued']++;
                    $stats['by_confidence'][$result->confidence]++;

                } catch (\Throwable $e) {
                    $stats['errors']++;
                    $this->error("\n❌ Erreur pour {$company->name}: " . $e->getMessage());
                }

                $bar->advance();
            }
        });

        $bar->setMessage('Terminé!');
        $bar->finish();
        $this->newLine(2);

        return $stats;
    }

    /**
     * Display results
     */
    protected function displayResults(array $stats)
    {
        $this->info('✅ Calcul terminé!');
        $this->newLine();

        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['Total entreprises', $stats['total']],
                ['Valorisées', $stats['valued'] . ' (' . round($stats['valued']/$stats['total']*100, 1) . '%)'],
                ['Ignorées (données insuffisantes)', $stats['skipped']],
                ['Erreurs', $stats['errors']],
                ['', ''],
                ['Confiance ÉLEVÉE', $stats['by_confidence']['high']],
                ['Confiance MOYENNE', $stats['by_confidence']['medium']],
                ['Confiance FAIBLE', $stats['by_confidence']['low']],
            ]
        );

        // Show sample
        if (!$this->option('dry-run') && $stats['valued'] > 0) {
            $this->newLine();
            $this->info('📋 Exemples de valorisations:');
            $this->displaySampleValuations();
        }
    }

    /**
     * Display sample valuations
     */
    protected function displaySampleValuations()
    {
        $samples = CompanyValuation::with('company')
            ->latest('calculated_at')
            ->limit(5)
            ->get();

        $rows = $samples->map(function ($valuation) {
            return [
                $valuation->company->name,
                number_format($valuation->valuation_median, 0, ',', ' ') . ' €',
                number_format($valuation->valuation_min, 0, ',', ' ') . ' €',
                number_format($valuation->valuation_max, 0, ',', ' ') . ' €',
                $valuation->confidence,
                implode(', ', $valuation->methods_used),
            ];
        })->toArray();

        $this->table(
            ['Entreprise', 'Valorisation médiane', 'Min', 'Max', 'Confiance', 'Méthodes'],
            $rows
        );
    }
}
