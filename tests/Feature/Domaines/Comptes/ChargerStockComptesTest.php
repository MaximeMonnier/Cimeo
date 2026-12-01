<?php

use App\Domaines\Commun\AppelsExternes\InpiFichiers\TransportFtp;
use App\Domaines\Commun\Fichiers\DisqueEntreprises;
use App\Domaines\Comptes\Regles\CompteMalForme;
use App\Domaines\Comptes\Regles\LiasseInpi;
use App\Models\Company;
use App\Models\FinancialData;
use App\Models\SireneEntreprise;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\Support\AppelsExternes\TransportFtpEssai;
use Tests\Support\StocksInpiEssai;

/*
 * Stock des comptes annuels de l'INPI (ADR-015, § Fichiers de l'INPI) : codes justes des liasses
 * complète et simplifiée, compte confidentiel ou d'un autre type sans montant, exercice retenu,
 * périmètre suivi seul.
 */

uses(RefreshDatabase::class);

const STOCK_COMPTES_ENTREPRISE = '552100554';
const STOCK_COMPTES_EMPLOYEUR = '443061841';
const STOCK_COMPTES_HORS_PERIMETRE = '356000000';

beforeEach(function (): void {
    Date::setTestNow('2026-11-30 10:00:00');
    Sleep::fake(syncWithCarbon: true);
    Storage::fake(DisqueEntreprises::NOM);
    config([
        'services.inpi_fichiers.utilisateur' => 'utilisateur-essai',
        'services.inpi_fichiers.mot_de_passe' => 'mot-de-passe-essai',
    ]);

    $this->entreprise = Company::factory()->create(['siren' => STOCK_COMPTES_ENTREPRISE]);
    SireneEntreprise::query()->create(['siren' => STOCK_COMPTES_EMPLOYEUR, 'est_employeur' => true]);
});

/**
 * @param  list<array<string, mixed>|string>  $comptes
 */
function stockDesComptes(array $comptes): void
{
    app()->instance(TransportFtp::class, new TransportFtpEssai([
        StocksInpiEssai::COMPTES => StocksInpiEssai::archive(['stock_000001.json' => $comptes]),
    ]));
}

/** @return array<string, array{total_assets: int|null, equity: int|null}> le bilan écrit, par SIREN et clôture */
function bilansEcrits(): array
{
    $bilans = [];

    foreach (FinancialData::query()->orderBy('siren')->orderBy('fiscal_year_end')->get() as $ligne) {
        $bilans["{$ligne->siren} {$ligne->fiscal_year_end->toDateString()}"] = [
            'total_assets' => $ligne->total_assets === null ? null : (int) $ligne->total_assets,
            'equity' => $ligne->equity === null ? null : (int) $ligne->equity,
        ];
    }

    return $bilans;
}

test('ne prend jamais EE, DL ou DI pour un autre montant que le leur : total CO net, capitaux propres DL', function (): void {
    stockDesComptes([StocksInpiEssai::complete(STOCK_COMPTES_ENTREPRISE, '2024-12-31', 2_942_582, 2_840_377)]);

    expect(Artisan::call('comptes:charger-stock-inpi'))->toBe(0);

    $ligne = FinancialData::query()->sole();

    expect(bilansEcrits())->toBe([STOCK_COMPTES_ENTREPRISE.' 2024-12-31' => ['total_assets' => 2_942_582, 'equity' => 2_840_377]])
        ->and($ligne->revenue)->toBeNull()
        ->and($ligne->profit)->toBeNull()
        ->and($ligne->company_id)->toBe($this->entreprise->id)
        ->and($ligne->fiscal_year)->toBe(2024)
        ->and($ligne->bilan_source)->toBe('inpi_stock')
        ->and($ligne->bilan_maj_le->toDateString())->toBe('2026-03-20')
        ->and($ligne->source)->toBe('inpi_stock');
});

test('la liasse simplifiée se lit aux codes 110 et 142, net de l\'exercice', function (): void {
    stockDesComptes([StocksInpiEssai::simplifiee(STOCK_COMPTES_EMPLOYEUR, '2024-06-30', 77_168, 17_745)]);

    Artisan::call('comptes:charger-stock-inpi');

    expect(bilansEcrits())->toBe([STOCK_COMPTES_EMPLOYEUR.' 2024-06-30' => ['total_assets' => 77_168, 'equity' => 17_745]])
        ->and(FinancialData::query()->value('company_id'))->toBeNull();
});

test('les comptes partiellement confidentiels et à publication simplifiée publient leur bilan ; un compte confidentiel, supprimé ou d\'une autre liasse n\'écrit rien', function (): void {
    stockDesComptes([
        StocksInpiEssai::complete(STOCK_COMPTES_ENTREPRISE, '2023-12-31', 500_000, 120_000, '2'),
        StocksInpiEssai::complete(STOCK_COMPTES_ENTREPRISE, '2017-12-31', 170_000, 17_000, '3'),
        StocksInpiEssai::complete(STOCK_COMPTES_ENTREPRISE, '2016-12-31', 160_000, 16_000, '4'),
        StocksInpiEssai::complete(STOCK_COMPTES_ENTREPRISE, '2022-12-31', 400_000, 100_000, '1'),
        StocksInpiEssai::compte(STOCK_COMPTES_ENTREPRISE, '2021-12-31', 'C', ['CO' => ['m3' => 300_000]], supprime: true),
        ['siren' => STOCK_COMPTES_ENTREPRISE, 'deleted' => true, 'bilanSaisi' => []],
        StocksInpiEssai::compte(STOCK_COMPTES_ENTREPRISE, '2020-12-31', 'K', ['CO' => ['m3' => 9_000_000], 'DL' => ['m1' => 1_000_000]]),
        StocksInpiEssai::compte(STOCK_COMPTES_ENTREPRISE, '2019-12-31', 'B', ['A1' => ['m1' => 42]]),
    ]);

    expect(Artisan::call('comptes:charger-stock-inpi'))->toBe(0)
        ->and(bilansEcrits())->toBe([
            STOCK_COMPTES_ENTREPRISE.' 2016-12-31' => ['total_assets' => 160_000, 'equity' => 16_000],
            STOCK_COMPTES_ENTREPRISE.' 2017-12-31' => ['total_assets' => 170_000, 'equity' => 17_000],
            STOCK_COMPTES_ENTREPRISE.' 2023-12-31' => ['total_assets' => 500_000, 'equity' => 120_000],
        ])
        ->and(Artisan::output())->toContain('comptes sans bilan à écrire (supprimés, confidentiels, autre liasse, sans montant) : 5');
});

test('un exercice par année : la clôture la plus tardive est gardée', function (): void {
    stockDesComptes([
        StocksInpiEssai::complete(STOCK_COMPTES_ENTREPRISE, '2024-06-30', 100_000, 10_000),
        StocksInpiEssai::complete(STOCK_COMPTES_ENTREPRISE, '2024-12-31', 200_000, 20_000),
        StocksInpiEssai::complete(STOCK_COMPTES_ENTREPRISE, '2023-12-31', 300_000, 30_000),
    ]);

    Artisan::call('comptes:charger-stock-inpi');

    expect(bilansEcrits())->toBe([
        STOCK_COMPTES_ENTREPRISE.' 2023-12-31' => ['total_assets' => 300_000, 'equity' => 30_000],
        STOCK_COMPTES_ENTREPRISE.' 2024-12-31' => ['total_assets' => 200_000, 'equity' => 20_000],
    ]);
});

test('deux clôtures d\'une année dans deux entrées du stock, sur deux lignes de l\'ancien code : une seule ligne reste, la plus tardive', function (): void {
    FinancialData::factory()->for($this->entreprise)->create(['fiscal_year' => 2024, 'fiscal_year_end' => '2024-06-30']);
    FinancialData::factory()->for($this->entreprise)->create(['fiscal_year' => 2024, 'fiscal_year_end' => '2024-12-31']);
    app()->instance(TransportFtp::class, new TransportFtpEssai([
        StocksInpiEssai::COMPTES => StocksInpiEssai::archive([
            'stock_000001.json' => [StocksInpiEssai::complete(STOCK_COMPTES_ENTREPRISE, '2024-12-31', 200_000, 20_000)],
            'stock_000002.json' => [StocksInpiEssai::complete(STOCK_COMPTES_ENTREPRISE, '2024-06-30', 100_000, 10_000)],
        ]),
    ]));

    Artisan::call('comptes:charger-stock-inpi');

    expect(bilansEcrits())->toBe([
        STOCK_COMPTES_ENTREPRISE.' 2024-12-31' => ['total_assets' => 200_000, 'equity' => 20_000],
    ]);
});

test('un SIREN hors du périmètre suivi est ignoré, même mal formé ; un compte suivi mal formé est un échec compté qui n\'arrête rien', function (): void {
    stockDesComptes([
        StocksInpiEssai::complete(STOCK_COMPTES_HORS_PERIMETRE, '2024-12-31', 1_000, 100),
        ['siren' => STOCK_COMPTES_HORS_PERIMETRE, 'bilanSaisi' => []],
        ['siren' => STOCK_COMPTES_ENTREPRISE, 'bilanSaisi' => []],
        ['bilanSaisi' => []],
        StocksInpiEssai::complete(STOCK_COMPTES_ENTREPRISE, '2024-12-31', 2_000, 200),
    ]);

    expect(Artisan::call('comptes:charger-stock-inpi'))->toBe(1)
        ->and(bilansEcrits())->toBe([STOCK_COMPTES_ENTREPRISE.' 2024-12-31' => ['total_assets' => 2_000, 'equity' => 200]])
        ->and(Artisan::output())->toContain('traités : 1, échecs : 2')
        ->toContain('comptes hors du périmètre suivi : 2');
});

test('le bilan rejoint le compte de résultat du même exercice, dont la source reste la première', function (): void {
    FinancialData::query()->create([
        'siren' => STOCK_COMPTES_ENTREPRISE, 'company_id' => $this->entreprise->id,
        'fiscal_year' => 2024, 'fiscal_year_end' => '2024-12-31', 'revenue' => 5_000_000,
        'source' => 'ratios_bce_inpi', 'compte_resultat_source' => 'ratios_bce_inpi', 'compte_resultat_maj_le' => '2026-11-01 00:00:00',
    ]);
    stockDesComptes([StocksInpiEssai::complete(STOCK_COMPTES_ENTREPRISE, '2024-12-31', 2_000_000, 800_000)]);

    Artisan::call('comptes:charger-stock-inpi');

    $ligne = FinancialData::query()->sole();

    expect((int) $ligne->revenue)->toBe(5_000_000)
        ->and((int) $ligne->total_assets)->toBe(2_000_000)
        ->and($ligne->source)->toBe('ratios_bce_inpi')
        ->and($ligne->bilan_source)->toBe('inpi_stock');
});

test('un montant absent du stock laisse celui qu\'un PDF a complété', function (): void {
    FinancialData::query()->create([
        'siren' => STOCK_COMPTES_ENTREPRISE, 'company_id' => $this->entreprise->id,
        'fiscal_year' => 2024, 'fiscal_year_end' => '2024-12-31', 'equity' => 444_000,
        'source' => 'pdf', 'equity_source' => 'pdf', 'equity_maj_le' => '2026-11-15 00:00:00',
    ]);
    stockDesComptes([StocksInpiEssai::compte(STOCK_COMPTES_ENTREPRISE, '2024-12-31', 'C', ['CO' => ['m3' => 1_500_000]])]);

    Artisan::call('comptes:charger-stock-inpi');

    $ligne = FinancialData::query()->sole();

    expect((int) $ligne->total_assets)->toBe(1_500_000)
        ->and((int) $ligne->equity)->toBe(444_000)
        ->and($ligne->equity_source)->toBe('pdf')
        ->and($ligne->source)->toBe('inpi_stock');
});

test('les montants négatifs et les colonnes vides se lisent ; un compte sans SIREN de neuf chiffres est mal formé', function (): void {
    $liasse = LiasseInpi::depuis(StocksInpiEssai::compte(STOCK_COMPTES_ENTREPRISE, '2024-12-31', 'C', [
        'CO' => ['m1' => 9, 'm3' => 50_000],
        'DL' => ['m1' => -12_345],
    ]));

    expect($liasse?->totalBilan)->toBe(50_000)
        ->and($liasse?->capitauxPropres)->toBe(-12_345)
        ->and(LiasseInpi::depuis(StocksInpiEssai::compte(STOCK_COMPTES_ENTREPRISE, '2024-12-31', 'C', ['EE' => ['m1' => 7]])))->toBeNull()
        ->and(fn () => LiasseInpi::depuis(StocksInpiEssai::complete('12345', '2024-12-31', 1, 1)))->toThrow(CompteMalForme::class)
        ->and(fn () => LiasseInpi::depuis('pas un compte'))->toThrow(CompteMalForme::class);
});
