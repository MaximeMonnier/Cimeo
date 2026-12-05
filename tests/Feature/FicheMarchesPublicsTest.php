<?php

use App\Models\Company;
use App\Models\PublicContract;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;

uses(RefreshDatabase::class);

/*
 * Depuis `marches:importer` (#626), une ligne de `public_contracts` est un marché d'un titulaire, porté
 * par sa dernière modification : la fiche compte chaque ligne, quel que soit son `modification_id`.
 */

test('la fiche compte chaque marché, modifié ou non, dans le total, les actifs et le montant', function (): void {
    Date::setTestNow('2026-12-07 10:00:00');
    $entreprise = Company::factory()->create();

    foreach ([
        ['uid' => 'INITIAL', 'modification_id' => 0, 'montant' => 100, 'date_fin_estimee' => '2027-01-01'],
        ['uid' => 'MODIFIE', 'modification_id' => 2, 'montant' => 300, 'date_fin_estimee' => '2027-06-01'],
        ['uid' => 'FINI', 'modification_id' => 1, 'montant' => 50, 'date_fin_estimee' => '2025-01-01'],
        ['uid' => 'SANS-FIN', 'modification_id' => 3, 'montant' => null, 'date_fin_estimee' => null],
    ] as $marche) {
        PublicContract::query()->create($marche + ['siren' => $entreprise->siren]);
    }

    $this->actingAs(User::factory()->create())
        ->getJson("/api/companies/{$entreprise->id}/enrichment")
        ->assertOk()
        ->assertJsonPath('contracts_stats', ['total' => 4, 'actifs' => 3, 'montant_total' => 450])
        ->assertJsonCount(4, 'public_contracts')
        ->assertJsonMissingPath('public_contracts.0.modification_id');
});
