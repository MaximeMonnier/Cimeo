<?php

namespace Database\Factories;

use App\Models\OpportunityScore;
use Illuminate\Database\Eloquent\Factories\Factory;

class OpportunityScoreFactory extends Factory
{
    protected $model = OpportunityScore::class;

    public function definition(): array
    {
        $score = $this->faker->numberBetween(10, 95);
        $level = match (true) {
            $score >= 75 => 'excellent',
            $score >= 60 => 'good',
            $score >= 40 => 'medium',
            default      => 'low',
        };

        return [
            'score'    => $score,
            'level'    => $level,
            'confidence' => $this->faker->randomElement(['high', 'medium', 'low']),
            'criteria_details' => [
                'secteur'     => ['score' => $this->faker->numberBetween(5, 30), 'max' => 30],
                'sante'       => ['score' => $this->faker->numberBetween(5, 25), 'max' => 25],
                'taille'      => ['score' => $this->faker->numberBetween(0, 20), 'max' => 20],
                'fraicheur'   => ['score' => $this->faker->numberBetween(2, 15), 'max' => 15],
                'difficultes' => ['score' => $this->faker->numberBetween(0, 10), 'max' => 10],
            ],
            'recommendation' => $this->faker->sentence(),
            'calculated_at'  => $this->faker->dateTimeBetween('-30 days', 'now'),
        ];
    }

    public function excellent(): static
    {
        return $this->state(['score' => $this->faker->numberBetween(75, 95), 'level' => 'excellent']);
    }

    public function good(): static
    {
        return $this->state(['score' => $this->faker->numberBetween(60, 74), 'level' => 'good']);
    }

    public function low(): static
    {
        return $this->state(['score' => $this->faker->numberBetween(10, 39), 'level' => 'low']);
    }
}
