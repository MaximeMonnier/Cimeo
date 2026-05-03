<?php

namespace Database\Factories;

use App\Models\BodaccScan;
use Illuminate\Database\Eloquent\Factories\Factory;

class BodaccScanFactory extends Factory
{
    protected $model = BodaccScan::class;

    private static array $tribunaux = [
        'Tribunal de commerce de Paris',
        'Tribunal de commerce de Lyon',
        'Tribunal de commerce de Marseille',
        'Tribunal de commerce de Bordeaux',
        'Tribunal de commerce de Toulouse',
        'Tribunal de commerce de Nantes',
        'Tribunal de commerce de Lille',
        'Tribunal de commerce de Strasbourg',
    ];

    private static array $nafCodes = [
        '6201Z', '4711B', '5610A', '5610C', '4120A', '6820A', '4941A', '8211Z',
        '7022Z', '4321A', '9602B', '4719B', '6209Z', '6202A', '4339Z',
    ];

    public function definition(): array
    {
        $year    = $this->faker->numberBetween(2022, 2025);
        $type    = $this->faker->randomElement(['cession_fonds', 'modification', 'radiation']);
        $dateMin = $year . '-01-01';
        $dateMax = $year . '-12-31';

        $siren = str_pad((string) $this->faker->unique()->numberBetween(100000000, 999999999), 9, '0', STR_PAD_LEFT);

        // Données INPI (présentes sur ~60% des entrées après enrichissement)
        $hasInpi      = $this->faker->boolean(60);
        $birthYear    = $this->faker->numberBetween(1955, 1990);
        $birthMonth   = str_pad($this->faker->numberBetween(1, 12), 2, '0', STR_PAD_LEFT);

        return [
            'scan_year'               => $year,
            'siren'                   => $siren,
            'raison_sociale'          => $this->faker->company(),
            'type_annonce'            => $type,
            'sous_type'               => $type === 'cession_fonds' ? $this->faker->randomElement(['Vente', 'Apport']) : null,
            'date_publication'        => $this->faker->dateTimeBetween($dateMin, $dateMax)->format('Y-m-d'),
            'numero_annonce'          => $this->faker->numerify('####'),
            'tribunal'                => $this->faker->randomElement(self::$tribunaux),
            'code_naf'                => $this->faker->randomElement(self::$nafCodes),
            'tranche_effectif'        => $this->faker->randomElement(['NN', '01', '02', '03', '11', '21', '31']),
            'adresse_siege'           => $this->faker->streetAddress(),
            'code_postal'             => $this->faker->numerify('#####'),
            'forme_juridique'         => $this->faker->randomElement(['SARL', 'SAS', 'SA', 'EURL']),
            'date_creation_entreprise'=> $this->faker->dateTimeBetween('-20 years', '-2 years')->format('Y-m-d'),
            'source'                  => 'bodacc_' . $year,
            'enriched_at'             => $this->faker->optional(0.8)->dateTimeBetween('-6 months', 'now'),
            // INPI
            'capital_social'          => $hasInpi ? $this->faker->randomElement([1000, 5000, 10000, 50000, 100000]) : null,
            'nom_dirigeant'           => $hasInpi ? $this->faker->name() : null,
            'fonction_dirigeant'      => $hasInpi ? $this->faker->randomElement(['Président', 'Gérant', 'Directeur Général']) : null,
            'date_naissance_dirigeant'=> $hasInpi ? ($birthYear . '-' . $birthMonth) : null,
            'forme_juridique_inpi'    => $hasInpi ? $this->faker->randomElement(['5410', '5499', '5720', '6540']) : null,
            'nb_etablissements'       => $hasInpi ? $this->faker->numberBetween(1, 5) : null,
            'inpi_enriched_at'        => $hasInpi ? $this->faker->dateTimeBetween('-3 months', 'now') : null,
            // Cession
            'cession_type'            => $type === 'cession_fonds' ? $this->faker->randomElement(['judiciaire', 'amiable', 'unknown']) : 'unknown',
            'prix_cession'            => $type === 'cession_fonds' ? $this->faker->optional(0.4)->numberBetween(10_000, 2_000_000) : null,
            'siren_acheteur'          => $type === 'cession_fonds' ? $this->faker->optional(0.3)->numerify('#########') : null,
            'nom_acheteur'            => $type === 'cession_fonds' ? $this->faker->optional(0.3)->company() : null,
            'categorie_vente'         => $type === 'cession_fonds' ? $this->faker->optional(0.5)->randomElement([
                'Fonds de commerce', 'Branche d\'activité', 'Parts sociales', 'Actions'
            ]) : null,
        ];
    }

    public function cession(): static
    {
        return $this->state([
            'type_annonce' => 'cession_fonds',
            'cession_type' => $this->faker->randomElement(['judiciaire', 'amiable']),
        ]);
    }

    public function forYear(int $year): static
    {
        return $this->state([
            'scan_year'        => $year,
            'source'           => 'bodacc_' . $year,
            'date_publication' => $this->faker->dateTimeBetween($year . '-01-01', $year . '-12-31')->format('Y-m-d'),
        ]);
    }

    public function withInpi(): static
    {
        $birthYear  = $this->faker->numberBetween(1955, 1990);
        $birthMonth = str_pad($this->faker->numberBetween(1, 12), 2, '0', STR_PAD_LEFT);

        return $this->state([
            'capital_social'           => $this->faker->randomElement([1000, 5000, 10000, 50000, 100000]),
            'nom_dirigeant'            => $this->faker->name(),
            'date_naissance_dirigeant' => $birthYear . '-' . $birthMonth,
            'inpi_enriched_at'         => now()->subDays(rand(1, 60)),
        ]);
    }
}
