<?php

namespace App\Console\Commands;

use App\Models\Company;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AnalyzeFinancialPatterns extends Command
{
    protected $signature = 'analyze:financial-patterns
                            {--min-score=75 : Minimum score to analyze}';

    protected $description = 'Analyze financial patterns of top opportunities';

    public function handle()
    {
        $minScore = (int) $this->option('min-score');

        $this->info("📊 Analyse des patterns financiers (score >= {$minScore})");
        $this->newLine();

        // Récupérer les entreprises avec données financières
        $companies = Company::query()
            ->whereHas('opportunityScore', function($q) use ($minScore) {
                $q->where('score', '>=', $minScore);
            })
            ->whereHas('financialData', function($q) {
                $q->where('source', 'pappers');
            })
            ->with(['financialData' => function($q) {
                $q->where('source', 'pappers')
                  ->orderBy('fiscal_year', 'desc')
                  ->limit(1);
            }, 'opportunityScore'])
            ->get();

        if ($companies->isEmpty()) {
            $this->error("❌ Aucune donnée financière disponible");
            return 1;
        }

        $this->info("✅ Analyse de {$companies->count()} entreprises");
        $this->newLine();

        // Statistiques sur la profitabilité
        $profitable = $companies->filter(function($c) {
            return $c->financialData->first()?->profit > 0;
        });

        $this->info("💰 Profitabilité:");
        $this->info("   Bénéficiaires: {$profitable->count()} ({$this->percent($profitable->count(), $companies->count())}%)");
        $this->info("   Déficitaires: " . ($companies->count() - $profitable->count()));

        // Statistiques sur les ratios moyens
        $avgSolvency = $companies->avg(function($c) {
            return $c->financialData->first()?->solvency_ratio;
        });

        $avgDebt = $companies->avg(function($c) {
            return $c->financialData->first()?->ratio_endettement;
        });

        $this->newLine();
        $this->info("📈 Ratios moyens:");
        $this->info("   Solvabilité: " . round($avgSolvency, 1) . "%");
        $this->info("   Endettement: " . round($avgDebt * 100, 1) . "%");

        // Top 10 par CA
        $topByRevenue = $companies
            ->filter(function($c) {
                return $c->financialData->first()?->revenue > 0;
            })
            ->sortByDesc(function($c) {
                return $c->financialData->first()->revenue;
            })
            ->take(10);

        $this->newLine();
        $this->info("🏆 Top 10 par Chiffre d'Affaires:");
        $this->table(
            ['SIREN', 'Nom', 'CA', 'Score'],
            $topByRevenue->map(function($c) {
                return [
                    $c->siren,
                    substr($c->name, 0, 30),
                    number_format($c->financialData->first()->revenue) . '€',
                    $c->opportunityScore->score,
                ];
            })
        );

        // Secteurs les plus représentés
        $sectors = $companies->groupBy(function($c) {
            return substr($c->naf_code, 0, 2);
        })->map->count()->sortDesc()->take(5);

        $this->newLine();
        $this->info("🎯 Top 5 secteurs NAF:");
        foreach ($sectors as $naf => $count) {
            $this->info("   {$naf}: {$count} entreprises");
        }

        return 0;
    }

    protected function percent($value, $total): int
    {
        return $total > 0 ? round(($value / $total) * 100) : 0;
    }
}
