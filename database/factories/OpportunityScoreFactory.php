<?php

namespace Database\Factories;

use App\Models\OpportunityScore;
use App\Support\NiveauOpportunite;
use Illuminate\Database\Eloquent\Factories\Factory;

class OpportunityScoreFactory extends Factory
{
    protected $model = OpportunityScore::class;

    /** Plus petit score que tire la fabrique. */
    private const SCORE_MIN = 10;

    /** Plus grand score que tire `definition()`, au-dessus de `NiveauOpportunite::SEUIL_EXCELLENT`. */
    private const SCORE_MAX = 95;

    /**
     * Le niveau se calcule depuis le score que la ligne porte au final, par `NiveauOpportunite::fromScore()` : un
     * score donné à la création garde son niveau juste, un niveau donné n'est pas écrasé (R47).
     */
    public function definition(): array
    {
        return [
            'score' => $this->faker->numberBetween(self::SCORE_MIN, self::SCORE_MAX),
            'level' => fn (array $attributs): string => NiveauOpportunite::fromScore($attributs['score']),
            'confidence' => $this->faker->randomElement(['high', 'medium', 'low']),
            'criteria_details' => [
                'secteur' => ['score' => $this->faker->numberBetween(5, 30), 'max' => 30],
                'sante' => ['score' => $this->faker->numberBetween(5, 25), 'max' => 25],
                'taille' => ['score' => $this->faker->numberBetween(0, 20), 'max' => 20],
                'fraicheur' => ['score' => $this->faker->numberBetween(2, 15), 'max' => 15],
                'difficultes' => ['score' => $this->faker->numberBetween(0, 10), 'max' => 10],
            ],
            'recommendation' => $this->faker->sentence(),
            'calculated_at' => $this->faker->dateTimeBetween('-30 days', 'now'),
        ];
    }

    public function excellent(): static
    {
        return $this->state(['score' => $this->faker->numberBetween(NiveauOpportunite::SEUIL_EXCELLENT, self::SCORE_MAX)]);
    }

    public function good(): static
    {
        return $this->state(['score' => $this->faker->numberBetween(NiveauOpportunite::SEUIL_GOOD, NiveauOpportunite::SEUIL_EXCELLENT - 1)]);
    }

    public function low(): static
    {
        return $this->state(['score' => $this->faker->numberBetween(self::SCORE_MIN, NiveauOpportunite::SEUIL_MEDIUM - 1)]);
    }
}
