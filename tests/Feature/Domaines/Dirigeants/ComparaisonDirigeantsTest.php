<?php

use App\Domaines\Commun\Comparaison\Banc;
use App\Domaines\Commun\Comparaison\Rapport;
use App\Domaines\Dirigeants\Comparaison\ComparaisonDirigeants;
use App\Models\Company;
use App\Models\CompanyOfficer;
use App\Models\RneEntreprise;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Support\RneMock;
use Tests\Support\RnePayload;

/**
 * Comparaison du dirigeant écrit par l'ancien code à celui que le RNE donnerait (ADR-015).
 */
uses(RefreshDatabase::class);

const SIREN_COMPARE_UN = '100000009';
const SIREN_COMPARE_DEUX = '100000017';
const SIREN_COMPARE_TROIS = '100000025';

beforeEach(function (): void {
    Date::setTestNow('2026-11-29 10:00:00');
    Sleep::fake(syncWithCarbon: true);
    config(['services.inpi.username' => 'identifiant-de-test', 'services.inpi.password' => 'mot-de-passe-de-test']);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * Une cible dont l'ancien code a écrit un liquidateur (le plus âgé) et un gérant, sous leur code de fonction.
 */
function cibleDeLAncienCode(string $siren = SIREN_COMPARE_UN, string $source = 'inpi'): Company
{
    $cible = Company::factory()->create(['siren' => $siren, 'is_target' => true, 'capital' => 1000]);

    CompanyOfficer::factory()->for($cible)->create([
        'name' => 'Max Liquidateur', 'role' => '40', 'role_type' => 'legal', 'birth_date' => '1950-03-01', 'is_active' => true, 'source' => $source,
    ]);
    CompanyOfficer::factory()->for($cible)->create([
        'name' => 'Jean Dupont', 'role' => '30', 'role_type' => 'executive', 'birth_date' => '1970-04-01', 'is_active' => true, 'source' => $source,
    ]);

    return $cible;
}

function comparerLesDirigeants(int $echantillon = 10): Rapport
{
    return app(Banc::class)->comparer(app(ComparaisonDirigeants::class), $echantillon, 5);
}

test('l\'échantillon est pris parmi les cibles à mandats des anciennes sources, valides, ni retirées ni sans SIREN', function (): void {
    $retenue = cibleDeLAncienCode(SIREN_COMPARE_UN, 'annuaire');
    cibleDeLAncienCode(SIREN_COMPARE_DEUX, 'inpi_formalites');
    cibleDeLAncienCode('123456789');
    cibleDeLAncienCode(SIREN_COMPARE_TROIS, 'pappers');
    $nonCible = cibleDeLAncienCode('356000000');
    $nonCible->update(['is_target' => false]);

    $cles = app(ComparaisonDirigeants::class)->cles(10);

    expect($cles)->toHaveCount(2)
        ->and($cles)->toContain($retenue->id)
        ->and(app(ComparaisonDirigeants::class)->cles(1))->toHaveCount(1);
});

test('un liquidateur retenu par l\'ancien code compte un écart sur le dirigeant, sa fonction et sa naissance', function (): void {
    $cible = cibleDeLAncienCode();
    RneMock::parSiren([SIREN_COMPARE_UN => MockResponse::make(RnePayload::fiche([
        RnePayload::pouvoir('Dupont', ['Jean'], '30', '1970-04', ['dateEffet' => '2015-01-01']),
        RnePayload::pouvoir('Liquidateur', ['Max'], '40', '1950-03'),
    ], ['montantCapital' => 8000]))]);

    $colonnes = comparerLesDirigeants()->colonnes();

    expect($colonnes['dirigeant_nom'])->toMatchArray(['identiques' => 0, 'differents' => 1])
        ->and($colonnes['dirigeant_nom']['exemples'])->toBe([[$cible->id, 'Max Liquidateur', 'Jean Dupont']])
        ->and($colonnes['dirigeant_fonction']['exemples'])->toBe([[$cible->id, '40', 'Gérant']])
        ->and($colonnes['dirigeant_naissance']['exemples'])->toBe([[$cible->id, '1950-03', '1970-04']])
        ->and($colonnes['capital']['exemples'])->toBe([[$cible->id, '1000', '8000']])
        ->and($colonnes['rne_introuvable'])->toMatchArray(['identiques' => 1, 'differents' => 0]);
});

test('le même dirigeant au RNE ne compte aucun écart', function (): void {
    cibleDeLAncienCode();
    CompanyOfficer::query()->where('name', 'Max Liquidateur')->delete();
    RneMock::parSiren([SIREN_COMPARE_UN => MockResponse::make(RnePayload::fiche([RnePayload::pouvoir('Dupont', ['Jean'], '30', '1970-04')], ['montantCapital' => 1000]))]);

    $colonnes = comparerLesDirigeants()->colonnes();

    // La fonction diffère : l'ancien code la gardait en code (« 30 »), le RNE la rend en libellé.
    expect($colonnes['dirigeant_nom']['identiques'])->toBe(1)
        ->and($colonnes['dirigeant_naissance']['identiques'])->toBe(1)
        ->and($colonnes['capital']['identiques'])->toBe(1)
        ->and($colonnes['dirigeant_fonction']['differents'])->toBe(1);
});

test('un SIREN que le RNE ignore se compte à part, avec les valeurs de l\'ancien code', function (): void {
    cibleDeLAncienCode();
    RneMock::parSiren([]);

    $colonnes = comparerLesDirigeants()->colonnes();

    expect($colonnes['rne_introuvable'])->toMatchArray(['identiques' => 0, 'differents' => 1])
        ->and($colonnes['dirigeant_nom'])->toMatchArray(['identiques' => 1, 'differents' => 0]);
});

test('rien n\'est gardé en base : mandats, capital et dates sont ceux d\'avant', function (): void {
    $cible = cibleDeLAncienCode();
    RneMock::parSiren([SIREN_COMPARE_UN => MockResponse::make(RnePayload::fiche([RnePayload::pouvoir('Dupont', ['Jean'], '30')], ['montantCapital' => 8000]))]);

    comparerLesDirigeants();

    expect(CompanyOfficer::query()->pluck('source')->unique()->all())->toBe(['inpi'])
        ->and(CompanyOfficer::query()->where('is_active', true)->count())->toBe(2)
        ->and($cible->refresh()->capital)->toBe(1000)
        ->and($cible->rne_source)->toBeNull()
        ->and(RneEntreprise::query()->count())->toBe(0);
});

test('la commande domaines:comparer dirigeants est inscrite et rend un rapport', function (): void {
    cibleDeLAncienCode();
    RneMock::parSiren([SIREN_COMPARE_UN => MockResponse::make(RnePayload::fiche([RnePayload::pouvoir('Dupont', ['Jean'], '30')]))]);

    expect(Artisan::call('domaines:comparer', ['domaine' => 'dirigeants']))->toBe(0)
        ->and(Artisan::output())->toContain('dirigeant_nom');
});

test('la coupure du RNE est une erreur de clé, et trois de suite arrêtent la comparaison', function (): void {
    foreach ([SIREN_COMPARE_UN, SIREN_COMPARE_DEUX, SIREN_COMPARE_TROIS, '100000033'] as $siren) {
        cibleDeLAncienCode($siren);
    }

    RneMock::parSiren(array_fill_keys([SIREN_COMPARE_UN, SIREN_COMPARE_DEUX, SIREN_COMPARE_TROIS, '100000033'], MockResponse::make([], 401)));

    $rapport = comparerLesDirigeants();

    expect($rapport->clesEnErreur())->toBe(3)
        ->and($rapport->arret())->toContain('pannes de suite');
});

test('une fiche mal formée est une erreur de clé, sans arrêter la comparaison', function (): void {
    cibleDeLAncienCode();
    cibleDeLAncienCode(SIREN_COMPARE_DEUX);
    RneMock::parSiren([
        SIREN_COMPARE_UN => MockResponse::make(['siren' => SIREN_COMPARE_UN]),
        SIREN_COMPARE_DEUX => MockResponse::make(RnePayload::fiche([RnePayload::pouvoir('Dupont', ['Jean'], '30')])),
    ]);

    $rapport = comparerLesDirigeants();

    expect($rapport->clesEnErreur())->toBe(1)
        ->and($rapport->arret())->toBeNull()
        ->and($rapport->colonnes()['dirigeant_nom']['identiques'] + $rapport->colonnes()['dirigeant_nom']['differents'])->toBe(1);
});

test('le tirage écarte les SIREN invalides avant la limite', function (): void {
    $valide = cibleDeLAncienCode(SIREN_COMPARE_UN);

    foreach (['100000001', '100000002', '100000003', '100000004'] as $invalide) {
        cibleDeLAncienCode($invalide);
    }

    expect(app(ComparaisonDirigeants::class)->cles(1))->toBe([$valide->id]);
});

test('sur une fiche sans pouvoir, le nouveau dirigeant est vide même si un mandat du complément reste actif', function (): void {
    $cible = cibleDeLAncienCode();
    CompanyOfficer::factory()->for($cible)->create([
        'name' => 'Eve Complément', 'role_code' => '30', 'type' => 'pp', 'is_active' => true,
        'source' => 'recherche_entreprises', 'dirigeants_source' => 'recherche_entreprises',
    ]);
    RneMock::parSiren([SIREN_COMPARE_UN => MockResponse::make(RnePayload::fiche([]))]);

    $colonnes = comparerLesDirigeants()->colonnes();

    expect($colonnes['dirigeant_nom']['exemples'][0][2])->toBeNull();
});
