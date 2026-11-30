<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\FinancialData;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Simule les données DataInfogreffe / INPI comptes annuels.
 * Codes liasse fiscale : CA=EE, Résultat=HN, Total actif=DL, Capitaux=DI
 */
class FinancialDataFactory extends Factory
{
    protected $model = FinancialData::class;

    /**
     * Le SIREN est celui de l'entreprise, que `for()` ne pose qu'après la définition.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (FinancialData $ligne): void {
            if ($ligne->siren === null && $ligne->company_id !== null) {
                $ligne->siren = Company::withTrashed()->whereKey($ligne->company_id)->value('siren');
            }
        });
    }

    public function definition(): array
    {
        $revenue = $this->faker->numberBetween(50_000, 5_000_000);
        $grossProfit = (int) ($revenue * $this->faker->randomFloat(2, 0.10, 0.45));
        $profit = (int) ($revenue * $this->faker->randomFloat(2, -0.05, 0.15));
        $totalAssets = (int) ($revenue * $this->faker->randomFloat(2, 0.5, 2.0));
        $equity = (int) ($totalAssets * $this->faker->randomFloat(2, 0.1, 0.6));
        $liabilities = $totalAssets - $equity;

        $year = $this->faker->numberBetween(2020, 2024);

        return [
            'fiscal_year' => $year,
            'fiscal_year_end' => $year.'-12-31',
            'revenue' => $revenue,
            'gross_profit' => $grossProfit,
            'gross_result' => $grossProfit,
            'profit' => $profit,
            'ebitda' => (int) ($profit * $this->faker->randomFloat(2, 1.1, 1.8)),
            'total_assets' => $totalAssets,
            'total_liabilities' => max(0, $liabilities),
            'equity' => $equity,
            'employees' => $this->faker->optional(0.7)->numberBetween(1, 100),
            'debt_ratio' => $liabilities > 0 ? round($liabilities / $totalAssets * 100, 2) : null,
            'liquidity_ratio' => round($this->faker->randomFloat(2, 0.5, 2.5), 2),
            'profitability_ratio' => round($profit / $revenue * 100, 2),
            'solvency_ratio' => $totalAssets > 0 ? round($equity / $totalAssets * 100, 2) : null,
            'revenue_trend' => round($this->faker->randomFloat(2, -30.0, 30.0), 2),
            'profit_trend' => round($this->faker->randomFloat(2, -50.0, 50.0), 2),
            'source' => $this->faker->randomElement(['infogreffe', 'inpi', 'pappers']),
        ];
    }

    public function forYear(int $year): static
    {
        return $this->state([
            'fiscal_year' => $year,
            'fiscal_year_end' => $year.'-12-31',
        ]);
    }

    public function fromInfogreffe(): static
    {
        return $this->state(['source' => 'infogreffe']);
    }

    public function fromInpi(): static
    {
        return $this->state(['source' => 'inpi']);
    }

    public function deficitaire(): static
    {
        $revenue = $this->faker->numberBetween(50_000, 2_000_000);

        return $this->state([
            'revenue' => $revenue,
            'profit' => -(int) ($revenue * $this->faker->randomFloat(2, 0.05, 0.30)),
            'profitability_ratio' => round($this->faker->randomFloat(2, -30.0, -1.0), 2),
        ]);
    }
}
