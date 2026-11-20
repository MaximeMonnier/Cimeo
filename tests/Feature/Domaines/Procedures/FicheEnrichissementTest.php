<?php

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('la route d\'enrichissement de la fiche rend chaque bloc', function (): void {
    $entreprise = Company::factory()->create();

    $this->actingAs(User::factory()->create())
        ->getJson("/api/companies/{$entreprise->id}/enrichment")
        ->assertOk()
        ->assertJsonStructure([
            'difficulty_reasons',
            'procedure_timeline',
            'financial_data',
            'officers',
            'valuation',
            'public_contracts',
            'contracts_stats',
            'enrichment_stats',
        ]);
});
