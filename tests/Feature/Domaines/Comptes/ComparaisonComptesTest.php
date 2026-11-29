<?php

use App\Domaines\Commun\AppelsExternes\Economie\LireLignesJeu;
use App\Domaines\Commun\Comparaison\Banc;
use App\Domaines\Commun\Comparaison\Rapport;
use App\Domaines\Comptes\Comparaison\ComparaisonComptes;
use App\Models\Company;
use App\Models\FinancialData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

/**
 * Comparaison du dernier exercice écrit par l'ancien code à celui du jeu des ratios (ADR-015).
 */
uses(RefreshDatabase::class);

const SIREN_COMPARE_COMPTES = '552100554';
const SIREN_COMPARE_COMPTES_DEUX = '732829320';

beforeEach(function (): void {
    Date::setTestNow('2026-11-29 10:00:00');
    Sleep::fake(syncWithCarbon: true);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * Une cible dont l'ancien code a écrit un exercice.
 *
 * @param  array<string, mixed>  $exercice
 */
function cibleAuxComptesAnciens(string $siren = SIREN_COMPARE_COMPTES, array $exercice = []): Company
{
    $cible = Company::factory()->create(['siren' => $siren, 'is_target' => true]);

    FinancialData::factory()->for($cible)->create($exercice + [
        'fiscal_year' => 2022,
        'fiscal_year_end' => '2022-12-31',
        'revenue' => 1_000_000,
        'profit' => 50_000,
        'ebitda' => 90_000,
        'source' => 'datainfogreffe',
    ]);

    return $cible;
}

/**
 * @param  list<array<string, mixed>>  $lignes  champs du jeu ; la ligne par défaut est celle de l'exercice 2023 d'une cible
 */
function jeuDesRatiosParSiren(array $lignes): MockClient
{
    MockClient::destroyGlobal();

    return MockClient::global([
        LireLignesJeu::class => MockResponse::make(['total_count' => count($lignes), 'results' => $lignes]),
    ]);
}

/**
 * @param  array<string, mixed>  $remplace
 * @return array<string, mixed>
 */
function ligneDeLApiRatios(array $remplace = []): array
{
    return $remplace + [
        'siren' => SIREN_COMPARE_COMPTES,
        'date_cloture_exercice' => '2023-12-31',
        'chiffre_d_affaires' => 1_200_000,
        'ebe' => 150_000,
        'resultat_net' => 80_000,
        'confidentiality' => 'Public',
        'type_bilan' => 'C',
    ];
}

function comparerLesComptes(int $echantillon = 10): Rapport
{
    return app(Banc::class)->comparer(app(ComparaisonComptes::class), $echantillon, 5);
}

test('l\'échantillon est pris parmi les cibles à comptes de l\'ancien code, valides, ni retirées ni sans SIREN', function (): void {
    $retenue = cibleAuxComptesAnciens(SIREN_COMPARE_COMPTES);
    cibleAuxComptesAnciens('123456789');
    $nonCible = cibleAuxComptesAnciens(SIREN_COMPARE_COMPTES_DEUX);
    $nonCible->update(['is_target' => false]);
    $retiree = cibleAuxComptesAnciens('100000009');
    $retiree->delete();
    Company::factory()->create(['siren' => '100000017', 'is_target' => true]);
    $dejaChargee = cibleAuxComptesAnciens('100000025', ['compte_resultat_source' => 'ratios_bce_inpi']);

    $cles = app(ComparaisonComptes::class)->cles(10);

    expect($cles)->toBe([$retenue->id])
        ->and($cles)->not->toContain($dejaChargee->id);
});

test('l\'échantillon demandé borne la liste', function (): void {
    foreach (range(1, 3) as $rang) {
        cibleAuxComptesAnciens(['552100554', '732829320', '100000009'][$rang - 1]);
    }

    expect(app(ComparaisonComptes::class)->cles(2))->toHaveCount(2)
        ->and(app(ComparaisonComptes::class)->cles(1000))->toHaveCount(3);
});

test('le dernier exercice de l\'ancien code est comparé à celui du jeu, écart par colonne', function (): void {
    cibleAuxComptesAnciens();
    jeuDesRatiosParSiren([
        ligneDeLApiRatios(),
        ligneDeLApiRatios(['date_cloture_exercice' => '2022-12-31', 'chiffre_d_affaires' => 1_000_000, 'ebe' => 90_000, 'resultat_net' => 50_000]),
    ]);

    $colonnes = comparerLesComptes()->colonnes();

    expect($colonnes['cloture'])->toMatchArray(['identiques' => 0, 'differents' => 1])
        ->and($colonnes['chiffre_d_affaires'])->toMatchArray(['differents' => 1])
        ->and($colonnes['resultat'])->toMatchArray(['differents' => 1])
        ->and($colonnes['ebe'])->toMatchArray(['differents' => 1])
        ->and($colonnes['chiffre_d_affaires']['exemples'][0])->toBe([FinancialData::query()->value('company_id'), '1000000', '1200000']);
});

test('un exercice du jeu de même clôture et de mêmes chiffres n\'écarte rien', function (): void {
    cibleAuxComptesAnciens();
    jeuDesRatiosParSiren([ligneDeLApiRatios(['date_cloture_exercice' => '2022-12-31', 'chiffre_d_affaires' => 1_000_000, 'ebe' => 90_000, 'resultat_net' => 50_000])]);

    $colonnes = comparerLesComptes()->colonnes();

    expect(array_sum(array_column($colonnes, 'differents')))->toBe(0)
        ->and(array_sum(array_column($colonnes, 'identiques')))->toBe(4);
});

test('un SIREN sans ligne dans le jeu garde l\'ancien exercice', function (): void {
    cibleAuxComptesAnciens();
    jeuDesRatiosParSiren([]);

    $rapport = comparerLesComptes();

    expect(array_sum(array_column($rapport->colonnes(), 'differents')))->toBe(0)
        ->and($rapport->clesEnErreur())->toBe(0);
});

test('les comptes consolidés du jeu ne sont pas comparés', function (): void {
    cibleAuxComptesAnciens();
    jeuDesRatiosParSiren([ligneDeLApiRatios(['type_bilan' => 'K', 'chiffre_d_affaires' => 74_000_000_000])]);

    expect(comparerLesComptes()->colonnes()['chiffre_d_affaires'])->toMatchArray(['identiques' => 1, 'differents' => 0]);
});

test('rien ne reste écrit : la comparaison n\'ajoute ni ne change aucune ligne', function (): void {
    cibleAuxComptesAnciens();
    jeuDesRatiosParSiren([ligneDeLApiRatios()]);
    $avant = FinancialData::query()->orderBy('id')->get()->toArray();

    comparerLesComptes();

    expect(FinancialData::query()->orderBy('id')->get()->toArray())->toBe($avant);
});

test('le SIREN est demandé au service economie, sans quitter la porte', function (): void {
    cibleAuxComptesAnciens();
    $client = jeuDesRatiosParSiren([]);

    comparerLesComptes();

    $client->assertSent(function ($requete, $reponse): bool {
        $adresse = $reponse->getPendingRequest()->getUrl();
        $parametres = $reponse->getPendingRequest()->query()->all();

        return str_starts_with($adresse, 'https://data.economie.gouv.fr/api/explore/v2.1/catalog/datasets/ratios_inpi_bce/records')
            && $parametres['where'] === 'siren="'.SIREN_COMPARE_COMPTES.'"';
    });
});

test('un jeu en panne rend la clé en erreur', function (): void {
    cibleAuxComptesAnciens();
    MockClient::global([LireLignesJeu::class => MockResponse::make(['message' => 'panne'], 503)]);

    $rapport = comparerLesComptes();

    expect($rapport->clesEnErreur())->toBe(1);
});

test('domaines:comparer comptes lance cette comparaison', function (): void {
    cibleAuxComptesAnciens();
    jeuDesRatiosParSiren([ligneDeLApiRatios()]);

    expect(Artisan::call('domaines:comparer', ['domaine' => 'comptes']))->toBe(0)
        ->and(Artisan::output())->toContain('chiffre_d_affaires');
});
