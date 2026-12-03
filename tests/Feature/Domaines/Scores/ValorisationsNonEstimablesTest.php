<?php

use App\Models\BodaccScan;
use App\Models\Company;
use App\Models\CompanyValuation;
use App\Models\OpportunityScore;
use App\Models\User;
use App\Repository\CessionsRepository;
use App\Repository\CompanyRepository;
use App\Services\AdminStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
 * Une valorisation « non estimable » (fourchette vide, ADR-016) est une ligne de `company_valuations` : les compteurs
 * de valorisations ne la comptent pas, pas plus qu'un vendeur valorisé dans la couverture des cibles.
 */
uses(RefreshDatabase::class);

/** Une cible scorée et cédée, valorisée ou « non estimable ». */
function uneCibleValorisee(string $siren, ?int $mediane): Company
{
    $cible = Company::factory()->create(['siren' => $siren, 'is_target' => true, 'naf_code' => '47.11Z']);
    OpportunityScore::factory()->create(['company_id' => $cible->id]);
    CompanyValuation::factory()->create([
        'company_id' => $cible->id, 'siren' => $siren, 'valuation_median' => $mediane,
        'valuation_min' => $mediane === null ? null : $mediane - 10_000, 'valuation_max' => $mediane === null ? null : $mediane + 10_000,
    ]);
    BodaccScan::factory()->create(['siren' => $siren, 'type_annonce' => 'cession_fonds', 'sous_type' => 'vente', 'scan_year' => 2026, 'code_naf' => '47.11Z']);

    return $cible;
}

beforeEach(function (): void {
    uneCibleValorisee('552100554', 100_000);
    uneCibleValorisee('732829320', null);
    CompanyValuation::factory()->create(['company_id' => null, 'siren' => '400000006', 'valuation_median' => 50_000]);
});

test('la Synthèse ne compte que les cibles estimables, au total comme par secteur', function (): void {
    $synthese = app(CessionsRepository::class)->getSyntheseStats(0);

    expect($synthese['nb_valorisees'])->toBe(1)
        ->and($synthese['valeur_par_secteur']->sum('nb_entreprises'))->toBe(1);
});

test('le tableau de bord Cessions ne compte pas une valorisation non estimable', function (): void {
    $this->actingAs(User::factory()->create())
        ->getJson('/api/module-cessions/vue-ensemble')
        ->assertOk()
        ->assertJsonPath('module_reprise.valorisees', 2);
});

test('la couverture de l\'admin ne compte que les cibles scorées estimables', function (): void {
    $barre = collect(app(AdminStatusService::class)->getStatus()['coverage']['module_reprise']['items'])
        ->firstWhere('label', 'Valorisation calculée');

    expect($barre['value'])->toBe(1)
        ->and($barre['total'])->toBe(2);
});

test('le tableau de bord ne compte que les cibles scorées estimables', function (): void {
    $stats = app(CompanyRepository::class)->getDashboardStats();

    expect($stats['total_valuations'])->toBe(1)
        ->and($stats['total_scored'])->toBe(2);
});

test('un secteur sans valorisation estimable ne sort pas dans le classement de la Synthèse', function (): void {
    $cible = uneCibleValorisee('652014051', null);
    $cible->update(['naf_code' => '41.20A']);
    BodaccScan::query()->where('siren', '652014051')->update(['code_naf' => '41.20A']);

    expect(app(CessionsRepository::class)->getSyntheseStats(0)['valeur_par_secteur'])->toHaveCount(1);
});
