<?php

namespace Database\Factories;

use App\Models\CompanyValuation;
use Illuminate\Database\Eloquent\Factories\Factory;

class CompanyValuationFactory extends Factory
{
    protected $model = CompanyValuation::class;

    public function definition(): array
    {
        $min    = $this->faker->numberBetween(20_000, 500_000);
        $median = (int) ($min * $this->faker->randomFloat(2, 1.3, 1.8));
        $max    = (int) ($median * $this->faker->randomFloat(2, 1.2, 1.7));

        return [
            'valuation_min'    => $min,
            'valuation_median' => $median,
            'valuation_max'    => $max,
            'confidence'       => $this->faker->randomElement(['high', 'medium', 'low']),
            'methods_used'     => $this->faker->randomElements(
                ['multiples_effectifs', 'multiples_ca', 'patrimoniale'],
                $this->faker->numberBetween(1, 3)
            ),
            'explanation'    => 'Valorisation calculée sur ' . $this->faker->numberBetween(1, 3) . ' méthode(s).',
            'calculated_at'  => $this->faker->dateTimeBetween('-30 days', 'now'),
        ];
    }
}
