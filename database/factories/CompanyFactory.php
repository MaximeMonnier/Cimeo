<?php

namespace Database\Factories;

use App\Domaines\Commun\Rattachement\Rattachement;
use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

class CompanyFactory extends Factory
{
    protected $model = Company::class;

    private static array $nafCodes = [
        '6201Z' => 'Programmation informatique',
        '6202A' => 'Conseil en systèmes et logiciels informatiques',
        '6209Z' => 'Autres activités informatiques',
        '4711B' => 'Commerce d\'alimentation générale',
        '4719B' => 'Autres commerces de détail en magasin non spécialisé',
        '5610A' => 'Restauration traditionnelle',
        '5610C' => 'Restauration de type rapide',
        '4120A' => 'Construction de maisons individuelles',
        '6820A' => 'Location de logements',
        '4941A' => 'Transports routiers de fret interurbains',
        '8211Z' => 'Services administratifs combinés de bureau',
        '7022Z' => 'Conseil pour les affaires et autres conseils de gestion',
        '4321A' => 'Travaux d\'installation électrique dans tous locaux',
        '4339Z' => 'Autres travaux de finition',
        '9602B' => 'Soins de beauté',
    ];

    private static array $healthStatuses = [
        'liquidation' => 'liquidation',
        'judicial_recovery' => 'redressement judiciaire',
        'collective_procedure' => 'sauvegarde',
        'in_difficulty' => 'en difficulté',
        'healthy' => 'saine',
    ];

    private static array $villes = [
        ['Paris', '75008'],
        ['Lyon', '69001'],
        ['Marseille', '13001'],
        ['Toulouse', '31000'],
        ['Bordeaux', '33000'],
        ['Nantes', '44000'],
        ['Strasbourg', '67000'],
        ['Lille', '59000'],
        ['Montpellier', '34000'],
        ['Rennes', '35000'],
        ['Grenoble', '38000'],
        ['Nice', '06000'],
        ['Toulon', '83000'],
        ['Clermont-Ferrand', '63000'],
        ['Dijon', '21000'],
    ];

    public function definition(): array
    {
        $nafCode = $this->faker->randomKey(self::$nafCodes);
        $ville = $this->faker->randomElement(self::$villes);
        $status = $this->faker->randomElement(array_keys(self::$healthStatuses));
        $isTarget = in_array($status, ['liquidation', 'judicial_recovery', 'collective_procedure', 'in_difficulty']);

        // Clé de Luhn juste : le rattachement écarte un SIREN mal formé (`Rattachement::valider()`).
        $huitChiffres = (string) $this->faker->unique()->numberBetween(10000000, 99999999);
        $siren = $huitChiffres.Rattachement::cleDeLuhn($huitChiffres);

        $effectifs = $this->faker->randomElement([0, 1, 2, 3, 5, 8, 10, 15, 20, 30, 50, 75, 100]);

        return [
            'siren' => $siren,
            'name' => $this->faker->company(),
            'naf_code' => $nafCode,
            'ape_label' => self::$nafCodes[$nafCode],
            'effectifs' => $effectifs,
            'creation_date' => $this->faker->dateTimeBetween('-20 years', '-1 year'),
            'address' => $this->faker->streetAddress().', '.$ville[0],
            'city' => $ville[0],
            'postal_code' => $ville[1],
            'latitude' => $this->faker->latitude(42.0, 51.0),
            'longitude' => $this->faker->longitude(-4.0, 8.0),
            'legal_form' => $this->faker->randomElement(['SARL', 'SAS', 'SA', 'EURL', 'SNC']),
            'capital' => $this->faker->optional(0.7)->randomElement([1000, 5000, 10000, 50000, 100000]),
            'health_status' => $status,
            'is_target' => $isTarget,
            'procedure_date' => $isTarget ? $this->faker->dateTimeBetween('-3 years', 'now') : null,
            'source' => 'bodacc',
            'last_synced_at' => $this->faker->dateTimeBetween('-30 days', 'now'),
            // INPI
            'nb_etablissements' => $this->faker->optional(0.6)->numberBetween(1, 5),
            'nb_representants' => $this->faker->optional(0.6)->numberBetween(1, 3),
            'inpi_has_bilans_pdf' => $this->faker->optional(0.4)->boolean(),
            'inpi_enriched_at' => $this->faker->optional(0.6)->dateTimeBetween('-6 months', 'now'),
        ];
    }

    public function liquidation(): static
    {
        return $this->state([
            'health_status' => 'liquidation',
            'is_target' => true,
            'procedure_date' => $this->faker->dateTimeBetween('-2 years', '-1 month'),
        ]);
    }

    public function redressement(): static
    {
        return $this->state([
            'health_status' => 'judicial_recovery',
            'is_target' => true,
            'procedure_date' => $this->faker->dateTimeBetween('-1 year', 'now'),
        ]);
    }

    public function healthy(): static
    {
        return $this->state([
            'health_status' => 'healthy',
            'is_target' => false,
            'procedure_date' => null,
        ]);
    }

    public function withInpi(): static
    {
        return $this->state([
            'capital' => $this->faker->randomElement([1000, 5000, 10000, 50000, 100000]),
            'nb_etablissements' => $this->faker->numberBetween(1, 5),
            'nb_representants' => $this->faker->numberBetween(1, 3),
            'inpi_has_bilans_pdf' => $this->faker->boolean(40),
            'inpi_enriched_at' => now()->subDays(rand(1, 90)),
        ]);
    }
}
