<?php

use App\Domaines\Commun\Comparaison\Banc;
use App\Domaines\Commun\Comparaison\Rapport;
use App\Domaines\Scores\Comparaison\ComparaisonValorisations;
use App\Models\Company;
use App\Models\CompanyValuation;
use App\Models\FinancialData;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;

/*
 * Comparaison, SIREN par SIREN, de la ligne que l'ancien calcul a écrite à celle que le nouveau écrirait (ADR-011,
 * ADR-016) : lancée avant la bascule par `domaines:comparer valorisations`, rien ne reste en base.
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    Date::setTestNow('2026-12-03 10:00:00');
    CarbonImmutable::setTestNow('2026-12-03 10:00:00');
});

afterEach(function (): void {
    Date::setTestNow();
    CarbonImmutable::setTestNow();
});

/**
 * Une cible valorisée par l'ancien calcul à 3 M€ (confiance moyenne) ; ses comptes donnent 1,65 M€ au nouveau.
 *
 * @param  array<string, mixed>  $entreprise
 */
function uneCibleValoriseeParLAncienCalcul(array $entreprise = []): Company
{
    $cible = Company::factory()->create($entreprise + ['is_target' => true, 'naf_code' => '62.01Z', 'health_status' => 'healthy', 'tranche_effectif' => null, 'effectifs' => 0]);
    FinancialData::factory()->create([
        'company_id' => $cible->id, 'siren' => $cible->siren, 'fiscal_year' => 2025, 'fiscal_year_end' => '2025-12-31',
        'revenue' => 1_000_000, 'profit' => 100_000, 'equity' => null,
    ]);
    CompanyValuation::factory()->create([
        'company_id' => $cible->id, 'valuation_min' => 2_000_000, 'valuation_median' => 3_000_000, 'valuation_max' => 4_000_000, 'confidence' => 'medium',
    ]);

    return $cible;
}

function comparerLesValorisations(int $echantillon = 10): Rapport
{
    return app(Banc::class)->comparer(app(ComparaisonValorisations::class), $echantillon, 5);
}

test('la comparaison des valorisations est inscrite', function (): void {
    expect(config('comparaison.domaines.valorisations'))->toBe(ComparaisonValorisations::class);

    $cible = uneCibleValoriseeParLAncienCalcul();
    Artisan::call('domaines:comparer', ['domaine' => 'valorisations', '--echantillon' => 5]);
    $sortie = Artisan::output();

    expect($sortie)->toContain('valuation_median')
        ->and($sortie)->toContain("valuation_median · clé {$cible->siren} : ancien « 3000000 », nouveau « 1650000 »")
        ->and($sortie)->toContain('Clés en erreur : 0');
});

test('l\'échantillon est pris parmi les valorisations de l\'ancien calcul, borné', function (): void {
    foreach (range(1, 3) as $rang) {
        uneCibleValoriseeParLAncienCalcul();
    }

    expect(app(ComparaisonValorisations::class)->cles(10))->toHaveCount(3)
        ->and(app(ComparaisonValorisations::class)->cles(2))->toHaveCount(2);
});

test('la fourchette et la confiance de l\'ancien calcul sont comparées, écart par colonne', function (): void {
    $cible = uneCibleValoriseeParLAncienCalcul();

    $colonnes = comparerLesValorisations()->colonnes();

    expect($colonnes['valuation_min']['exemples'][0])->toBe([$cible->siren, '2000000', '1237500'])
        ->and($colonnes['valuation_median']['exemples'][0])->toBe([$cible->siren, '3000000', '1650000'])
        ->and($colonnes['valuation_max']['exemples'][0])->toBe([$cible->siren, '4000000', '2062500'])
        ->and($colonnes['confidence']['exemples'][0])->toBe([$cible->siren, 'medium', 'high'])
        ->and($colonnes['dans_les_valorisations'])->toMatchArray(['identiques' => 1, 'differents' => 0]);
});

test('la valorisation d\'une entreprise qui n\'est plus cible est signalée comme retirée', function (): void {
    $cible = uneCibleValoriseeParLAncienCalcul(['is_target' => false]);

    $colonnes = comparerLesValorisations()->colonnes();

    expect($colonnes['dans_les_valorisations']['exemples'][0])->toBe([$cible->siren, '1', '0'])
        ->and($colonnes['valuation_median']['exemples'][0])->toBe([$cible->siren, '3000000', null]);
});

test('une cible sans base est non estimable : sa médiane devient vide (R49)', function (): void {
    $cible = uneCibleValoriseeParLAncienCalcul();
    FinancialData::query()->delete();

    $colonnes = comparerLesValorisations()->colonnes();

    expect($colonnes['valuation_median']['exemples'][0])->toBe([$cible->siren, '3000000', null])
        ->and($colonnes['dans_les_valorisations'])->toMatchArray(['identiques' => 1, 'differents' => 0]);
});

test('la comparaison n\'écrit rien en base', function (): void {
    $cible = uneCibleValoriseeParLAncienCalcul();
    $ancienne = uneCibleValoriseeParLAncienCalcul(['is_target' => false]);

    comparerLesValorisations();

    expect(CompanyValuation::query()->orderBy('company_id')->pluck('valuation_median', 'company_id')->all())->toBe([$cible->id => 3_000_000, $ancienne->id => 3_000_000])
        ->and(CompanyValuation::query()->whereNotNull('empreinte')->count())->toBe(0)
        ->and(CompanyValuation::query()->whereNotNull('base')->count())->toBe(0);
});
