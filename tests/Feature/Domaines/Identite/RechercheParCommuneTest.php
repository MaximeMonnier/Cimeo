<?php

use App\Models\Company;
use App\Repository\CompanyRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
 * Liste générale des entreprises, écran gardé (ADR-013) : l'adresse de l'identité ne porte que la
 * voie ; la recherche trouve encore une entreprise par sa ville ou son code postal.
 */

uses(RefreshDatabase::class);

/** @return list<string> */
function sirenTrouves(string $recherche): array
{
    return app(CompanyRepository::class)
        ->getPaginatedCompanies(['search' => $recherche])
        ->pluck('siren')->sort()->values()->all();
}

beforeEach(function (): void {
    Company::factory()->create(['siren' => '100000001', 'address' => '150 RUE LOUIS LANDI', 'postal_code' => '30900', 'city' => 'NIMES']);
    Company::factory()->create(['siren' => '100000002', 'address' => '5 PL LUCIEN BRUNEAU', 'postal_code' => '08300', 'city' => 'SAULT-LES-RETHEL']);
});

test('la recherche trouve une entreprise par sa ville', function (): void {
    expect(sirenTrouves('nimes'))->toBe(['100000001']);
});

test('la recherche trouve une entreprise par son code postal', function (): void {
    expect(sirenTrouves('08300'))->toBe(['100000002']);
});

test('la recherche trouve toujours une entreprise par sa voie', function (): void {
    expect(sirenTrouves('LUCIEN BRUNEAU'))->toBe(['100000002']);
});
