<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\CompanyOfficer;
use Illuminate\Database\Eloquent\Factories\Factory;

class CompanyOfficerFactory extends Factory
{
    protected $model = CompanyOfficer::class;

    /**
     * Le SIREN est celui de l'entreprise, que `for()` ne pose qu'après la définition.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (CompanyOfficer $ligne): void {
            if ($ligne->siren === null && $ligne->company_id !== null) {
                $ligne->siren = Company::withTrashed()->whereKey($ligne->company_id)->value('siren');
            }
        });
    }

    private static array $roles = [
        'Président' => 'executive',
        'Directeur Général' => 'executive',
        'Gérant' => 'executive',
        'Administrateur' => 'board',
        'Président du Conseil' => 'board',
        'Liquidateur judiciaire' => 'legal',
        'Mandataire judiciaire' => 'legal',
        'Commissaire aux comptes' => 'officer',
    ];

    public function definition(): array
    {
        $role = $this->faker->randomKey(self::$roles);
        $roleType = self::$roles[$role];

        // Dirigeant entre 35 et 75 ans — important pour Module Vendeur
        $birthYear = now()->year - $this->faker->numberBetween(35, 75);
        $birthDate = $birthYear.'-'.str_pad($this->faker->numberBetween(1, 12), 2, '0', STR_PAD_LEFT).'-'.str_pad($this->faker->numberBetween(1, 28), 2, '0', STR_PAD_LEFT);

        return [
            'name' => $this->faker->name(),
            'role' => $role,
            'role_type' => $roleType,
            'type' => 'pp',
            'appointment_date' => $this->faker->optional(0.8)->dateTimeBetween('-10 years', '-1 month'),
            'removal_date' => $roleType === 'legal' ? $this->faker->optional(0.3)->dateTimeBetween('-6 months', 'now') : null,
            'birth_date' => $birthDate,
            'is_active' => $roleType !== 'legal' || $this->faker->boolean(70),
            'source' => $this->faker->randomElement(['inpi', 'pappers']),
        ];
    }

    public function ageSenior(): static
    {
        return $this->state(function () {
            $birthYear = now()->year - $this->faker->numberBetween(58, 75);

            return [
                'birth_date' => $birthYear.'-06-15',
            ];
        });
    }

    public function liquidateur(): static
    {
        return $this->state([
            'role' => 'Liquidateur judiciaire',
            'role_type' => 'legal',
            'type' => 'pp',
            'is_active' => true,
        ]);
    }
}
