<?php

use App\Models\Company;
use App\Models\CompanyOfficer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

/**
 * Reprise des mandats de l'ancien code (#534, #552) : mandats anciens d'un SIREN couvert par le
 * nouveau code effacés, actifs compris, ceux d'un SIREN non couvert gardés ;
 * `--essai` compte sans écrire.
 */
uses(RefreshDatabase::class);

const TACHE_REPRENDRE_DIRIGEANTS = 'dirigeants:reprendre-anciens';
const SIREN_COUVERT = '552100554';
const SIREN_NON_COUVERT = '732829320';

/**
 * Deux SIREN : l'un couvert par un mandat du RNE, l'autre non ; chacun a un mandat ancien fermé,
 * un inactif et un actif.
 */
function mandatsAReprendre(): void
{
    $couvert = Company::factory()->create(['siren' => SIREN_COUVERT]);
    $nonCouvert = Company::factory()->create(['siren' => SIREN_NON_COUVERT]);

    CompanyOfficer::factory()->for($couvert)->create(['name' => 'Nouveau RNE', 'source' => 'rne', 'dirigeants_source' => 'rne', 'is_active' => true, 'removal_date' => null]);

    foreach ([$couvert, $nonCouvert] as $entreprise) {
        CompanyOfficer::factory()->for($entreprise)->create(['name' => 'Ancien fermé', 'source' => 'annuaire', 'is_active' => true, 'removal_date' => '2025-01-01']);
        CompanyOfficer::factory()->for($entreprise)->create(['name' => 'Ancien inactif', 'source' => 'inpi', 'is_active' => false, 'removal_date' => null]);
        CompanyOfficer::factory()->for($entreprise)->create(['name' => 'Ancien actif', 'source' => 'pappers', 'is_active' => true, 'removal_date' => null]);
    }
}

/**
 * @return list<string>
 */
function nomsDesMandats(string $siren): array
{
    return CompanyOfficer::query()->where('siren', $siren)->orderBy('name')->pluck('name')->all();
}

test('l\'essai à blanc compte sans rien écrire', function (): void {
    mandatsAReprendre();
    $avant = CompanyOfficer::query()->orderBy('id')->get()->toArray();

    expect(Artisan::call(TACHE_REPRENDRE_DIRIGEANTS, ['--essai' => true]))->toBe(0);

    $sortie = Artisan::output();

    expect($sortie)->toContain('mandats anciens à effacer : 3')
        ->and($sortie)->toContain('mandats anciens gardés : 3')
        ->and(CompanyOfficer::query()->orderBy('id')->get()->toArray())->toBe($avant);
});

test('les mandats anciens d\'un SIREN couvert sont effacés, actifs compris, ceux d\'un SIREN non couvert gardés', function (): void {
    mandatsAReprendre();

    expect(Artisan::call(TACHE_REPRENDRE_DIRIGEANTS))->toBe(0)
        ->and(nomsDesMandats(SIREN_COUVERT))->toBe(['Nouveau RNE'])
        ->and(nomsDesMandats(SIREN_NON_COUVERT))->toBe(['Ancien actif', 'Ancien fermé', 'Ancien inactif']);
});

test('un mandat du complément de la Recherche d\'entreprises couvre aussi le SIREN', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_COUVERT]);
    CompanyOfficer::factory()->for($entreprise)->create(['name' => 'Complément', 'source' => 'recherche_entreprises', 'dirigeants_source' => 'recherche_entreprises', 'is_active' => true, 'removal_date' => null]);
    CompanyOfficer::factory()->for($entreprise)->create(['name' => 'Ancien fermé', 'source' => 'annuaire', 'is_active' => false, 'removal_date' => '2025-01-01']);
    CompanyOfficer::factory()->for($entreprise)->create(['name' => 'Ancien actif', 'source' => 'annuaire', 'is_active' => true, 'removal_date' => null]);

    Artisan::call(TACHE_REPRENDRE_DIRIGEANTS);

    expect(nomsDesMandats(SIREN_COUVERT))->toBe(['Complément']);
});

test('une seconde reprise ne trouve plus rien', function (): void {
    mandatsAReprendre();
    Artisan::call(TACHE_REPRENDRE_DIRIGEANTS);
    $apres = CompanyOfficer::query()->orderBy('id')->get()->toArray();

    Artisan::call(TACHE_REPRENDRE_DIRIGEANTS);
    $sortie = Artisan::output();

    expect($sortie)->toContain('mandats anciens effacés : 0')
        ->and(CompanyOfficer::query()->orderBy('id')->get()->toArray())->toBe($apres);
});
