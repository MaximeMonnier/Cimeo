<?php

use App\Models\Company;
use App\Models\FinancialData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

/**
 * Reprise des comptes de l'ancien code (#534) : lignes `inpi` effacées, bilan décalé de l'ancien
 * import vidé, SIREN rempli ; `--essai` compte sans écrire.
 */
uses(RefreshDatabase::class);

const TACHE_REPRENDRE_COMPTES = 'comptes:reprendre-anciens';
const SIREN_COMPTES = '552100554';

/**
 * Une ligne `inpi`, une `datainfogreffe` au bilan de l'ancien code, une reprise par les ratios qui
 * garde ce bilan, une dont le bilan vient d'un PDF, une dont le bilan vient du stock du RNE (#535),
 * et une `datainfogreffe` écrite sans SIREN.
 *
 * @return array<string, FinancialData>
 */
function comptesAReprendre(): array
{
    $entreprise = Company::factory()->create(['siren' => SIREN_COMPTES]);
    $ligne = fn (int $annee, array $champs): FinancialData => FinancialData::factory()->for($entreprise)->forYear($annee)->create($champs);

    $lignes = [
        'inpi' => $ligne(2019, ['source' => 'inpi', 'revenue' => 900_000, 'total_assets' => 400_000, 'equity' => 20_000]),
        'datainfogreffe' => $ligne(2020, ['source' => 'datainfogreffe', 'revenue' => 500_000, 'total_assets' => 300_000, 'equity' => 15_000]),
        'reprise_ratios' => $ligne(2021, [
            'source' => 'ratios_bce_inpi', 'revenue' => 600_000, 'total_assets' => 350_000, 'equity' => 18_000,
            'compte_resultat_source' => 'ratios_bce_inpi', 'compte_resultat_maj_le' => '2026-11-30 10:00:00',
        ]),
        'pdf' => $ligne(2022, [
            'source' => 'pdf', 'revenue' => 700_000, 'total_assets' => 380_000, 'equity' => 19_000,
            'total_assets_source' => 'pdf', 'total_assets_maj_le' => '2026-11-30 10:00:00',
            'equity_source' => 'pdf', 'equity_maj_le' => '2026-11-30 10:00:00',
        ]),
        'bilan_rne' => $ligne(2018, [
            'source' => 'inpi_stock', 'revenue' => null, 'total_assets' => 320_000, 'equity' => 17_000,
            'bilan_source' => 'inpi_stock', 'bilan_maj_le' => '2026-11-30 10:00:00',
        ]),
        'sans_siren' => $ligne(2023, ['source' => 'datainfogreffe', 'revenue' => 800_000, 'total_assets' => null, 'equity' => null]),
    ];
    FinancialData::query()->whereKey($lignes['sans_siren']->id)->update(['siren' => null]);

    return $lignes;
}

test('l\'essai à blanc compte sans rien écrire', function (): void {
    comptesAReprendre();
    $avant = FinancialData::query()->orderBy('id')->get()->toArray();

    expect(Artisan::call(TACHE_REPRENDRE_COMPTES, ['--essai' => true]))->toBe(0);

    $sortie = Artisan::output();

    expect($sortie)->toContain('lignes inpi à effacer : 1')
        ->and($sortie)->toContain("total_assets de l'ancien code à vider : 2")
        ->and($sortie)->toContain("equity de l'ancien code à vider : 2")
        ->and($sortie)->toContain('lignes sans SIREN à remplir : 1')
        ->and(FinancialData::query()->orderBy('id')->get()->toArray())->toBe($avant);
});

test('les lignes inpi sont effacées, le bilan de l\'ancien code vidé, celui d\'un PDF gardé', function (): void {
    $lignes = comptesAReprendre();

    expect(Artisan::call(TACHE_REPRENDRE_COMPTES))->toBe(0)
        ->and(FinancialData::query()->find($lignes['inpi']->id))->toBeNull();

    foreach (['datainfogreffe', 'reprise_ratios'] as $cle) {
        $ligne = $lignes[$cle]->refresh();

        expect($ligne->total_assets)->toBeNull($cle)
            ->and($ligne->equity)->toBeNull($cle)
            ->and($ligne->revenue)->not->toBeNull($cle);
    }

    foreach (['pdf' => [380_000, 19_000], 'bilan_rne' => [320_000, 17_000]] as $cle => [$actif, $capitaux]) {
        expect($lignes[$cle]->refresh()->total_assets)->toBe($actif, $cle)
            ->and($lignes[$cle]->equity)->toBe($capitaux, $cle);
    }
});

test('une ligne sans SIREN dont l\'exercice est repris sous le SIREN de l\'entreprise est effacée', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_COMPTES]);
    $ancienne = FinancialData::factory()->for($entreprise)->forYear(2024)->create(['source' => 'datainfogreffe', 'total_assets' => null, 'equity' => null]);
    FinancialData::query()->whereKey($ancienne->id)->update(['siren' => null]);
    $nouvelle = FinancialData::factory()->forYear(2024)->create(['siren' => SIREN_COMPTES, 'company_id' => null, 'source' => 'ratios_bce_inpi']);

    Artisan::call(TACHE_REPRENDRE_COMPTES, ['--essai' => true]);
    $essai = Artisan::output();

    expect(Artisan::call(TACHE_REPRENDRE_COMPTES))->toBe(0);
    $sortie = Artisan::output();

    expect($essai)->toContain('lignes sans SIREN à remplir : 0')
        ->and($essai)->toContain('lignes sans SIREN à effacer, exercice repris par le nouveau code : 1')
        ->and($sortie)->toContain('lignes sans SIREN effacées, exercice repris par le nouveau code : 1')
        ->and(FinancialData::query()->find($ancienne->id))->toBeNull()
        ->and(FinancialData::query()->find($nouvelle->id))->not->toBeNull()
        ->and(FinancialData::query()->whereNull('siren')->count())->toBe(0);
});

test('l\'essai ne compte pas parmi les lignes à remplir une ligne inpi sans SIREN, que la reprise efface', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_COMPTES]);
    $inpi = FinancialData::factory()->for($entreprise)->forYear(2024)->create(['source' => 'inpi']);
    FinancialData::query()->whereKey($inpi->id)->update(['siren' => null]);

    Artisan::call(TACHE_REPRENDRE_COMPTES, ['--essai' => true]);
    $sortie = Artisan::output();

    expect($sortie)->toContain('lignes inpi à effacer : 1')
        ->and($sortie)->toContain('lignes sans SIREN à remplir : 0');
});

test('une ligne écrite sans SIREN reçoit celui de son entreprise', function (): void {
    $lignes = comptesAReprendre();

    Artisan::call(TACHE_REPRENDRE_COMPTES);

    expect($lignes['sans_siren']->refresh()->siren)->toBe(SIREN_COMPTES)
        ->and(Artisan::output())->toContain('lignes sans SIREN remplies : 1');
});

test('une seconde reprise ne trouve plus rien', function (): void {
    comptesAReprendre();
    Artisan::call(TACHE_REPRENDRE_COMPTES);
    $apres = FinancialData::query()->orderBy('id')->get()->toArray();

    Artisan::call(TACHE_REPRENDRE_COMPTES);
    $sortie = Artisan::output();

    expect($sortie)->toContain('lignes inpi effacées : 0')
        ->and($sortie)->toContain('valeurs du bilan vidées : 0')
        ->and($sortie)->toContain('lignes sans SIREN remplies : 0')
        ->and(FinancialData::query()->orderBy('id')->get()->toArray())->toBe($apres);
});

test('la reprise n\'entre dans aucune chaîne', function (): void {
    expect(Artisan::all()[TACHE_REPRENDRE_COMPTES]->chaine())->toBeNull();
});
