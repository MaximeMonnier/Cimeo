<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\OpportunityScore;
use App\Support\CacheKeys;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class RecalculateScoresWithFinancials extends Command
{
    protected $signature = 'scores:recalculate-with-financials
                            {--limit=500 : Number of companies to recalculate}
                            {--dry-run : Show what would change without saving}';

    protected $description = 'Recalculate opportunity scores using enriched financial data';

    public function handle()
    {
        $limit = (int) $this->option('limit');
        $dryRun = $this->option('dry-run');

        $this->info("🔄 Recalcul des scores avec données financières Pappers");
        $this->newLine();

        // Récupérer les entreprises avec données financières Pappers
        $companies = Company::query()
            ->whereHas('financialData', function($q) {
                $q->where('source', 'pappers');
            })
            ->with(['financialData' => function($q) {
                $q->where('source', 'pappers')
                  ->orderBy('fiscal_year', 'desc')
                  ->limit(3);
            }, 'opportunityScore'])
            ->limit($limit)
            ->get();

        if ($companies->isEmpty()) {
            $this->error("❌ Aucune entreprise avec données financières Pappers");
            return 1;
        }

        $this->info("✅ {$companies->count()} entreprises à recalculer");
        $this->newLine();

        $progressBar = $this->output->createProgressBar($companies->count());
        $progressBar->start();

        $stats = [
            'improved' => 0,
            'decreased' => 0,
            'unchanged' => 0,
            'changes' => [],
        ];

        foreach ($companies as $company) {
            $oldScore = $company->opportunityScore?->score ?? 0;
            $newScore = $this->calculateEnhancedScore($company);

            if ($newScore > $oldScore) {
                $stats['improved']++;
                if (count($stats['changes']) < 10) {
                    $stats['changes'][] = [
                        'siren' => $company->siren,
                        'name' => substr($company->name, 0, 30),
                        'old' => $oldScore,
                        'new' => $newScore,
                        'diff' => '+' . ($newScore - $oldScore),
                    ];
                }
            } elseif ($newScore < $oldScore) {
                $stats['decreased']++;
            } else {
                $stats['unchanged']++;
            }

            // Sauvegarder si pas en dry-run
            if (!$dryRun && $company->opportunityScore) {
                $company->opportunityScore->update([
                    'score' => $newScore,
                    'level' => $this->getLevel($newScore),
                ]);
            }

            $progressBar->advance();
        }

        $progressBar->finish();
        $this->newLine(2);

        // Résultats
        $this->info("📊 Résultats du recalcul:");
        $this->info("   📈 Améliorés: {$stats['improved']}");
        $this->info("   📉 Diminués: {$stats['decreased']}");
        $this->info("   ➡️  Inchangés: {$stats['unchanged']}");
        $this->newLine();

        if (!empty($stats['changes'])) {
            $this->info("🔝 Top 10 améliorations:");
            $this->table(
                ['SIREN', 'Nom', 'Ancien', 'Nouveau', 'Diff'],
                $stats['changes']
            );
        }

        if ($dryRun) {
            $this->newLine();
            $this->warn("🔍 Mode DRY-RUN - Aucun score n'a été modifié");
        } else {
            foreach (CacheKeys::ALL_SCORE_DEPENDENT as $key) {
                Cache::forget($key);
            }
            $this->newLine();
            $this->info("✅ Scores mis à jour!");
        }

        return 0;
    }

    /**
     * Calcule un score amélioré avec les données financières
     */
    protected function calculateEnhancedScore(Company $company): int
    {
        $score = $company->opportunityScore?->score ?? 0;
        $bonusPoints = 0;

        // Récupérer les 2 derniers exercices
        $finances = $company->financialData->sortByDesc('fiscal_year')->take(2);

        if ($finances->count() >= 2) {
            $latest = $finances->first();
            $previous = $finances->last();

            // Bonus pour profitabilité positive récente
            if ($latest->profit > 0 && $latest->profitability_ratio > 5) {
                $bonusPoints += 5;
            }

            // Bonus pour croissance du CA
            if ($latest->revenue && $previous->revenue && $latest->revenue > $previous->revenue) {
                $growth = (($latest->revenue - $previous->revenue) / $previous->revenue) * 100;
                if ($growth > 10) $bonusPoints += 5;
                elseif ($growth > 5) $bonusPoints += 3;
            }

            // Bonus pour bonne solvabilité
            if ($latest->solvency_ratio > 30) {
                $bonusPoints += 3;
            }

            // Bonus pour liquidité
            if ($latest->liquidity_generale > 1.5) {
                $bonusPoints += 2;
            }

            // Malus pour endettement élevé
            if ($latest->ratio_endettement > 0.7) {
                $bonusPoints -= 5;
            }

            // Malus pour pertes récurrentes
            if ($latest->profit < 0 && $previous->profit < 0) {
                $bonusPoints -= 5;
            }
        }

        // Appliquer les bonus/malus
        $newScore = min(100, max(0, $score + $bonusPoints));

        return $newScore;
    }

    protected function getLevel(int $score): string
    {
        if ($score >= 75) return 'excellent';
        if ($score >= 60) return 'good';
        if ($score >= 40) return 'medium';
        return 'low';
    }
}
