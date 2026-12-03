<?php

namespace Database\Factories;

use App\Domaines\Scores\Regles\Reprise\Difficultes;
use App\Domaines\Scores\Regles\Reprise\Fraicheur;
use App\Domaines\Scores\Regles\Reprise\Sante;
use App\Domaines\Scores\Regles\Reprise\Secteur;
use App\Domaines\Scores\Regles\Reprise\Taille;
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
                Secteur::NOM => $this->critere(Secteur::MAX, 5),
                Sante::NOM => $this->critere(Sante::MAX, 5),
                Taille::NOM => $this->critere(Taille::MAX, 0),
                Fraicheur::NOM => $this->critere(Fraicheur::MAX, 2),
                Difficultes::NOM => $this->critere(Difficultes::MAX, 0),
            ],
            'recommendation' => $this->faker->sentence(),
            'calculated_at' => $this->faker->dateTimeBetween('-30 days', 'now'),
        ];
    }

    /**
     * @return array{score: int, max: int, details: string}
     */
    private function critere(int $max, int $plancher): array
    {
        return ['score' => $this->faker->numberBetween($plancher, $max), 'max' => $max, 'details' => $this->faker->sentence(3)];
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
