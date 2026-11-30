<?php

use App\Models\Company;
use App\Models\CompanyOfficer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

/**
 * Reprise des mandats de l'ancien code (#534, #552) : SIREN rempli, mandats anciens d'un SIREN
 * couvert par le nouveau code effacés, actifs compris, ceux d'un SIREN non couvert gardés ;
 * `--essai` compte sans écrire.
 */
uses(RefreshDatabase::class);

const TACHE_REPRENDRE_DIRIGEANTS = 'dirigeants:reprendre-anciens';
const SIREN_COUVERT = '552100554';
const SIREN_NON_COUVERT = '732829320';

/**
 * Deux SIREN : l'un couvert par un mandat du RNE, l'autre non ; chacun a un mandat ancien fermé,
 * un inactif et un actif, et un mandat écrit sans SIREN.
 *
 * @return array{couvert: Company, non_couvert: Company, sans_siren: CompanyOfficer}
 */
function mandatsAReprendre(): array
{
    $couvert = Company::factory()->create(['siren' => SIREN_COUVERT]);
    $nonCouvert = Company::factory()->create(['siren' => SIREN_NON_COUVERT]);

    CompanyOfficer::factory()->for($couvert)->create(['name' => 'Nouveau RNE', 'source' => 'rne', 'dirigeants_source' => 'rne', 'is_active' => true, 'removal_date' => null]);

    foreach ([$couvert, $nonCouvert] as $entreprise) {
        CompanyOfficer::factory()->for($entreprise)->create(['name' => 'Ancien fermé', 'source' => 'annuaire', 'is_active' => true, 'removal_date' => '2025-01-01']);
        CompanyOfficer::factory()->for($entreprise)->create(['name' => 'Ancien inactif', 'source' => 'inpi', 'is_active' => false, 'removal_date' => null]);
        CompanyOfficer::factory()->for($entreprise)->create(['name' => 'Ancien actif', 'source' => 'pappers', 'is_active' => true, 'removal_date' => null]);
    }

    $sansSiren = CompanyOfficer::factory()->for($nonCouvert)->create(['name' => 'Sans SIREN', 'source' => 'inpi_formalites', 'is_active' => true, 'removal_date' => null]);
    $sansSirenCouvert = CompanyOfficer::factory()->for($couvert)->create(['name' => 'Sans SIREN couvert', 'source' => 'inpi_formalites', 'is_active' => true, 'removal_date' => null]);
    CompanyOfficer::query()->whereKey([$sansSiren->id, $sansSirenCouvert->id])->update(['siren' => null]);

    return ['couvert' => $couvert, 'non_couvert' => $nonCouvert, 'sans_siren' => $sansSiren];
}

/**
 * @return list<string>
 */
function nomsDesMandats(string $siren): array
{
    return CompanyOfficer::query()->where('siren', $siren)->orderBy('name')->pluck('name')->all();
}

test('l\'essai à blanc compte sans rien écrire', function (): void {
    $lignes = mandatsAReprendre();
    $avant = CompanyOfficer::query()->orderBy('id')->get()->toArray();

    expect(Artisan::call(TACHE_REPRENDRE_DIRIGEANTS, ['--essai' => true]))->toBe(0);

    $sortie = Artisan::output();

    expect($sortie)->toContain('mandats sans SIREN à remplir : 2')
        ->and($sortie)->toContain('mandats anciens à effacer : 3')
        ->and($sortie)->toContain('mandats anciens gardés : 5')
        ->and(CompanyOfficer::query()->orderBy('id')->get()->toArray())->toBe($avant)
        ->and($lignes['sans_siren']->refresh()->siren)->toBeNull();
});

test('les mandats anciens d\'un SIREN couvert sont effacés, actifs et sans SIREN compris, ceux d\'un SIREN non couvert gardés', function (): void {
    mandatsAReprendre();

    expect(Artisan::call(TACHE_REPRENDRE_DIRIGEANTS))->toBe(0)
        ->and(nomsDesMandats(SIREN_COUVERT))->toBe(['Nouveau RNE'])
        ->and(nomsDesMandats(SIREN_NON_COUVERT))->toBe(['Ancien actif', 'Ancien fermé', 'Ancien inactif', 'Sans SIREN']);
});

test('un mandat écrit sans SIREN reçoit celui de son entreprise, retirée comprise', function (): void {
    $lignes = mandatsAReprendre();
    $lignes['non_couvert']->delete();

    Artisan::call(TACHE_REPRENDRE_DIRIGEANTS);

    expect($lignes['sans_siren']->refresh()->siren)->toBe(SIREN_NON_COUVERT)
        ->and(Artisan::output())->toContain('mandats sans SIREN remplis : 2');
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

    expect($sortie)->toContain('mandats sans SIREN remplis : 0')
        ->and($sortie)->toContain('mandats anciens effacés : 0')
        ->and(CompanyOfficer::query()->orderBy('id')->get()->toArray())->toBe($apres);
});

test('la reprise passe chaque nuit, dans la chaîne', function (): void {
    expect(Artisan::all()[TACHE_REPRENDRE_DIRIGEANTS]->chaine())->toBe('nuit');
});
