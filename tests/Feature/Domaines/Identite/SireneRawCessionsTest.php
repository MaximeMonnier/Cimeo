<?php

use App\Models\BodaccScan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * `bodacc_scan.sirene_raw` n'est plus écrite (ADR-013) : les colonnes SIRENE de `bodacc_scan`,
 * réécrites par `IdentiteRegistre`, sont la seule source de la fiche cession.
 */

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->actingAs(User::factory()->create());
});

test('la fiche cession ne reprend ni NAF ni tranche figés dans sirene_raw', function (): void {
    BodaccScan::factory()->cession()->create([
        'siren' => '123456789',
        'raison_sociale' => 'Boulangerie Martin',
        'code_naf' => null,
        'tranche_effectif' => null,
        'sirene_raw' => ['uniteLegale' => [
            'trancheEffectifsUniteLegale' => '12',
            'periodesUniteLegale' => [['activitePrincipaleUniteLegale' => '56.10A']],
        ]],
    ]);

    $this->get('/module-cessions/cessions/123456789')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('cession.code_naf', null)
            ->where('cession.tranche_effectif', null)
            ->where('cession.raison_sociale', 'Boulangerie Martin'));
});

test('la fiche cession lit le NAF et la tranche des colonnes SIRENE', function (): void {
    BodaccScan::factory()->cession()->create([
        'siren' => '123456789',
        'code_naf' => '47.11Z',
        'tranche_effectif' => '03',
        'sirene_raw' => ['uniteLegale' => [
            'trancheEffectifsUniteLegale' => '12',
            'periodesUniteLegale' => [['activitePrincipaleUniteLegale' => '56.10A']],
        ]],
    ]);

    $this->get('/module-cessions/cessions/123456789')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('cession.code_naf', '47.11Z')
            ->where('cession.tranche_effectif', '03'));
});
