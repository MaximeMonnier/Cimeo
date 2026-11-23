<?php

namespace Database\Factories;

use App\Models\BodaccAnnouncement;
use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<BodaccAnnouncement>
 */
class BodaccAnnouncementFactory extends Factory
{
    protected $model = BodaccAnnouncement::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'external_id' => 'annonce-'.Str::uuid(),
        ];
    }

    /**
     * Rattache l'annonce à l'entreprise : son identifiant et son SIREN.
     */
    public function pourEntreprise(Company $entreprise): static
    {
        return $this->state(fn (): array => [
            'company_id' => $entreprise->id,
            'siren' => $entreprise->siren,
        ]);
    }

    /**
     * Annonce de la famille des procédures collectives.
     */
    public function collective(): static
    {
        return $this->state(fn (): array => [
            'famille_avis' => 'collective',
            'is_collective_procedure' => true,
        ]);
    }
}
