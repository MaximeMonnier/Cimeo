<?php

use App\Domaines\Scores\Taches\Valoriser;
use App\Models\Company;
use App\Models\CompanyValuation;
use App\Models\FinancialData;
use App\Models\HistoriqueTrancheEffectif;
use App\Models\SireneEntreprise;
use App\Models\TacheAvancement;
use App\Support\CacheKeys;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/*
 * `scores:valoriser` écrit la valorisation de chaque cible et de chaque vendeur (ADR-016) : une ligne par SIREN dans
 * `company_valuations`, réécrite seulement si son empreinte change, retirée quand l'entreprise n'est plus ni cible ni vendeur.
 */
uses(RefreshDatabase::class);

const JOUR_DE_LA_VALORISATION_ECRITE = '2026-12-03 10:00:00';

beforeEach(function (): void {
    Date::setTestNow(JOUR_DE_LA_VALORISATION_ECRITE);
    CarbonImmutable::setTestNow(JOUR_DE_LA_VALORISATION_ECRITE);
});

afterEach(function (): void {
    Date::setTestNow();
    CarbonImmutable::setTestNow();
});

/**
 * Une cible saine du secteur 62.01Z, sans tranche d'effectif ni comptes.
 *
 * @param  array<string, mixed>  $remplace
 */
function uneCibleAValoriser(array $remplace = []): Company
{
    return Company::factory()->create($remplace + [
        'is_target' => true, 'naf_code' => '62.01Z', 'health_status' => 'healthy', 'tranche_effectif' => null, 'effectifs' => 0,
    ]);
}

/**
 * Un exercice clos le `$cloture` de l'entreprise, rangé par son SIREN, sans aucune donnée sauf ce que `$remplace` donne.
 *
 * @param  array<string, mixed>  $remplace
 */
function desComptesAValoriser(Company $entreprise, string $cloture, array $remplace = []): FinancialData
{
    return FinancialData::factory()->create($remplace + [
        'company_id' => $entreprise->id, 'siren' => $entreprise->siren, 'fiscal_year' => (int) substr($cloture, 0, 4), 'fiscal_year_end' => $cloture,
        'revenue' => null, 'profit' => null, 'equity' => null,
    ]);
}

/**
 * Une entreprise du stock SIRENE, employeuse (tranche 12), que `companies` ne connaît pas : un vendeur.
 */
function unVendeurDuStock(string $siren): SireneEntreprise
{
    HistoriqueTrancheEffectif::query()->create(['siren' => $siren, 'tranche_effectif' => '12', 'source' => 'sirene', 'debut_le' => '2023-01-01', 'fin_le' => null]);

    return SireneEntreprise::query()->forceCreate([
        'siren' => $siren, 'raison_sociale' => 'Boulangerie du stock', 'categorie_juridique' => '5710', 'code_naf' => '47.11Z', 'est_employeur' => true,
        'tranche_effectif' => '12', 'code_postal' => '75008', 'ville' => 'Paris', 'departement' => '75', 'date_creation' => '2010-01-01',
        'imported_at' => '2026-11-01 00:00:00',
    ]);
}

function lancerLaValorisation(): string
{
    Artisan::call('scores:valoriser');

    return Artisan::output();
}

function laValorisationDe(string $siren): ?CompanyValuation
{
    return CompanyValuation::query()->where('siren', $siren)->first();
}

test('une cible écrit sa valorisation : fourchette, base, confiance, méthode, explication, date et empreinte', function (): void {
    $entreprise = uneCibleAValoriser();
    desComptesAValoriser($entreprise, '2025-12-31', ['revenue' => 1_000_000, 'profit' => 100_000]);

    $sortie = lancerLaValorisation();
    $valorisation = laValorisationDe($entreprise->siren);

    expect($valorisation->company_id)->toBe($entreprise->id)
        ->and([$valorisation->valuation_min, $valorisation->valuation_median, $valorisation->valuation_max])->toBe([1_237_500, 1_650_000, 2_062_500])
        ->and($valorisation->base)->toBe('comptes_recents')
        ->and($valorisation->confidence)->toBe('high')
        ->and($valorisation->methods_used)->toBe(['multiples_ca'])
        ->and($valorisation->explanation)->toContain('Comptes récents (exercice clos le 2025-12-31)')
        ->and($valorisation->details)->toMatchArray(['chiffre_affaires' => 1_000_000, 'coefficient_age' => 1.0])
        ->and($valorisation->empreinte)->toHaveLength(32)
        ->and($valorisation->calculated_at->toDateTimeString())->toBe('2026-12-03 10:00:00')
        ->and($sortie)->toContain('valorisations écrites : 1, retirées : 0');
});

test('une valorisation dont rien ne change est gardée : ni réécrite, ni datée de nouveau', function (): void {
    $entreprise = uneCibleAValoriser();
    desComptesAValoriser($entreprise, '2025-12-31', ['revenue' => 1_000_000, 'profit' => 100_000]);
    lancerLaValorisation();
    CompanyValuation::query()->toBase()->update(['calculated_at' => '2020-01-01 00:00:00']);
    $generation = CacheKeys::generationScores();

    $sortie = lancerLaValorisation();

    expect($sortie)->toContain('valorisations écrites : 0, retirées : 0')
        ->and(laValorisationDe($entreprise->siren)->calculated_at->toDateTimeString())->toBe('2020-01-01 00:00:00')
        ->and(CacheKeys::generationScores())->toBe($generation);
});

test('une valorisation est refaite quand un exercice arrive, ses caches périmés, sa date de création gardée (R48)', function (): void {
    $entreprise = uneCibleAValoriser();
    desComptesAValoriser($entreprise, '2025-12-31', ['revenue' => 1_000_000, 'profit' => 100_000]);
    lancerLaValorisation();
    CompanyValuation::query()->toBase()->update(['created_at' => '2020-01-01 00:00:00', 'calculated_at' => '2020-01-01 00:00:00']);
    Cache::put(CacheKeys::DASHBOARD_STATS, 'périmé');

    desComptesAValoriser($entreprise, '2026-06-30', ['revenue' => 1_200_000, 'profit' => 120_000]);
    $sortie = lancerLaValorisation();
    $valorisation = laValorisationDe($entreprise->siren);

    // 1 200 000 × 1,5 × rentabilité 1,10 (marge de 10 %) × croissance 1,10 (+20 %).
    expect($valorisation->valuation_median)->toBe(2_178_000)
        ->and($valorisation->created_at->toDateTimeString())->toBe('2020-01-01 00:00:00')
        ->and($valorisation->calculated_at->toDateTimeString())->toBe('2026-12-03 10:00:00')
        ->and(Cache::has(CacheKeys::DASHBOARD_STATS))->toBeFalse()
        ->and(CompanyValuation::query()->count())->toBe(1)
        ->and($sortie)->toContain('valorisations écrites : 1, retirées : 0');
});

test('la valorisation vieillit avec le temps : des comptes récents deviennent anciens', function (): void {
    $entreprise = uneCibleAValoriser();
    desComptesAValoriser($entreprise, '2024-12-31', ['revenue' => 1_000_000, 'profit' => 100_000]);
    lancerLaValorisation();
    $avant = laValorisationDe($entreprise->siren);

    // Le 10 janvier 2027, l'exercice est clos depuis plus de 24 mois : base ancienne, trois années civiles, coefficient 0,90.
    Date::setTestNow('2027-01-10 10:00:00');
    CarbonImmutable::setTestNow('2027-01-10 10:00:00');
    $sortie = lancerLaValorisation();
    $apres = laValorisationDe($entreprise->siren);

    expect($avant->base)->toBe('comptes_recents')
        ->and($apres->base)->toBe('comptes_anciens')
        ->and($apres->valuation_median)->toBe(1_485_000)
        ->and($apres->empreinte)->not->toBe($avant->empreinte)
        ->and($sortie)->toContain('valorisations écrites : 1');
});

test('une cible sans base est non estimable, et remplace son ancienne valorisation (R49)', function (): void {
    $entreprise = uneCibleAValoriser();
    CompanyValuation::factory()->create(['company_id' => $entreprise->id, 'valuation_median' => 999_999]);

    lancerLaValorisation();
    $valorisation = laValorisationDe($entreprise->siren);

    expect(CompanyValuation::query()->count())->toBe(1)
        ->and($valorisation->base)->toBe('aucune')
        ->and([$valorisation->valuation_min, $valorisation->valuation_median, $valorisation->valuation_max])->toBe([null, null, null])
        ->and($valorisation->methods_used)->toBe([])
        ->and($valorisation->explanation)->toBe('Non estimable : ni comptes ni effectif connus.');
});

test('un vendeur sans ligne companies est valorisé par son SIREN, company_id vide', function (): void {
    unVendeurDuStock('552100554');

    $sortie = lancerLaValorisation();
    $valorisation = laValorisationDe('552100554');

    // Tranche 12 (20 à 49 salariés), secteur 47 à 50 000 € par employé, sans difficulté connue : saine, 1,0.
    expect($valorisation->company_id)->toBeNull()
        ->and($valorisation->base)->toBe('effectif')
        ->and([$valorisation->valuation_min, $valorisation->valuation_median, $valorisation->valuation_max])->toBe([1_000_000, 1_750_000, 2_450_000])
        ->and($valorisation->confidence)->toBe('low')
        ->and($sortie)->toContain('valorisations écrites : 1');
});

test('les comptes d\'un vendeur sans ligne companies se lisent par SIREN', function (): void {
    unVendeurDuStock('552100554');
    FinancialData::factory()->create([
        'company_id' => null, 'siren' => '552100554', 'fiscal_year' => 2025, 'fiscal_year_end' => '2025-12-31',
        'revenue' => 1_000_000, 'profit' => 100_000, 'equity' => null,
    ]);

    lancerLaValorisation();

    // Secteur 47 : multiple 0,3, sans difficulté connue 1,0, rentabilité 1,10.
    expect(laValorisationDe('552100554'))->toMatchArray(['base' => 'comptes_recents', 'valuation_median' => 330_000]);
});

test('un vendeur sans ligne companies en perte au dernier exercice est valorisé fragile, comme dans sa ligne vendeur', function (): void {
    unVendeurDuStock('552100554');
    FinancialData::factory()->create([
        'company_id' => null, 'siren' => '552100554', 'fiscal_year' => 2025, 'fiscal_year_end' => '2025-12-31',
        'revenue' => 1_000_000, 'profit' => -50_000, 'equity' => null,
    ]);

    lancerLaValorisation();

    // Secteur 47 : multiple 0,3, fragile (in_difficulty) 0,75, déficit 0,85.
    expect(laValorisationDe('552100554'))->toMatchArray(['base' => 'comptes_recents', 'valuation_median' => 191_250])
        ->and(laValorisationDe('552100554')->details['coefficient_sante'])->toBe(0.75);
});

test('une cible se lit dans companies seule, comme au score reprise : le stock ne complète ni sa tranche ni son secteur', function (): void {
    $entreprise = uneCibleAValoriser(['tranche_effectif' => 'NN', 'naf_code' => null]);
    SireneEntreprise::query()->forceCreate([
        'siren' => $entreprise->siren, 'raison_sociale' => 'Cible', 'categorie_juridique' => '5710', 'code_naf' => '47.11Z', 'est_employeur' => true,
        'tranche_effectif' => '12', 'imported_at' => '2026-11-01 00:00:00',
    ]);

    lancerLaValorisation();

    expect(laValorisationDe($entreprise->siren)->base)->toBe('aucune');
});

test('une entreprise qui n\'est ni cible ni du stock employeur n\'a pas de valorisation', function (): void {
    uneCibleAValoriser(['is_target' => false]);
    SireneEntreprise::query()->forceCreate([
        'siren' => '552100554', 'raison_sociale' => 'Sans salarié', 'categorie_juridique' => '5710', 'code_naf' => '47.11Z', 'est_employeur' => false,
        'imported_at' => '2026-11-01 00:00:00',
    ]);

    expect(lancerLaValorisation())->toContain('valorisations écrites : 0, retirées : 0')
        ->and(CompanyValuation::query()->count())->toBe(0);
});

test('la valorisation d\'une entreprise qui n\'est plus ni cible ni vendeur est retirée (R48)', function (): void {
    $reste = uneCibleAValoriser();
    $sortie = uneCibleAValoriser();
    $supprimee = uneCibleAValoriser();
    unVendeurDuStock('552100554');
    lancerLaValorisation();
    expect(CompanyValuation::query()->count())->toBe(4);

    $sortie->update(['is_target' => false]);
    $supprimee->delete();
    $generation = CacheKeys::generationScores();
    $texte = lancerLaValorisation();

    expect(CompanyValuation::query()->orderBy('id')->pluck('siren')->all())->toBe([$reste->siren, '552100554'])
        ->and($texte)->toContain('retirées : 2')
        ->and(CacheKeys::generationScores())->toBeGreaterThan($generation);
});

test('la valorisation d\'un SIREN que plus rien ne désigne est retirée, celle d\'un vendeur est gardée', function (): void {
    unVendeurDuStock('552100554');
    CompanyValuation::factory()->create(['company_id' => null, 'siren' => '732829320']);

    $texte = lancerLaValorisation();

    expect(CompanyValuation::query()->pluck('siren')->all())->toBe(['552100554'])
        ->and($texte)->toContain('retirées : 1');
});

test('une valorisation ancienne sans SIREN est reprise sans doublon', function (): void {
    $entreprise = uneCibleAValoriser(['tranche_effectif' => '12']);
    CompanyValuation::factory()->create(['company_id' => $entreprise->id]);
    CompanyValuation::query()->toBase()->update(['siren' => null]);

    lancerLaValorisation();

    expect(CompanyValuation::query()->count())->toBe(1)
        ->and(CompanyValuation::query()->value('siren'))->toBe($entreprise->siren)
        ->and(CompanyValuation::query()->value('company_id'))->toBe($entreprise->id)
        ->and(CompanyValuation::query()->value('base'))->toBe('effectif');
});

test('une valorisation ancienne sans SIREN d\'une entreprise qui n\'est plus cible est retirée', function (): void {
    $entreprise = uneCibleAValoriser(['is_target' => false]);
    CompanyValuation::factory()->create(['company_id' => $entreprise->id]);
    CompanyValuation::query()->toBase()->update(['siren' => null]);

    lancerLaValorisation();

    expect(CompanyValuation::query()->count())->toBe(0);
});

test('lots par clé sans cible sautée (R41)', function (): void {
    // Trois lots de 1000 : un parcours par décalage sur une sélection qui rétrécit en sauterait.
    $lignes = [];

    for ($i = 1; $i <= 2001; $i++) {
        $lignes[] = ['siren' => (string) (300_000_000 + $i), 'name' => "Cible {$i}", 'is_target' => true, 'tranche_effectif' => '12'];
    }

    foreach (array_chunk($lignes, 500) as $lot) {
        Company::query()->insert($lot);
    }

    $sortie = lancerLaValorisation();

    expect(CompanyValuation::query()->count())->toBe(2001)
        ->and($sortie)->toContain('valorisations écrites : 2001, retirées : 0')
        ->and(lancerLaValorisation())->toContain('valorisations écrites : 0, retirées : 0');
});

test('lots par clé sans valorisation sautée, aussi quand le parcours retire ses lignes (R41)', function (): void {
    // 2001 valorisations dont l'entreprise n'est plus cible : un parcours par décalage sur cette sélection qui rétrécit en sauterait.
    $entreprises = [];

    for ($i = 1; $i <= 2001; $i++) {
        $entreprises[] = ['siren' => (string) (400_000_000 + $i), 'name' => "Ex-cible {$i}", 'is_target' => false];
    }

    foreach (array_chunk($entreprises, 500) as $lot) {
        Company::query()->insert($lot);
    }

    $valorisations = Company::query()->get(['id', 'siren'])->map(fn (Company $entreprise): array => [
        'company_id' => $entreprise->id, 'siren' => $entreprise->siren, 'valuation_min' => 1, 'valuation_median' => 2, 'valuation_max' => 3,
        'confidence' => 'low', 'methods_used' => '[]', 'calculated_at' => '2026-12-01 00:00:00',
    ])->all();

    foreach (array_chunk($valorisations, 500) as $lot) {
        CompanyValuation::query()->toBase()->insert($lot);
    }

    expect(lancerLaValorisation())->toContain('retirées : 2001')
        ->and(CompanyValuation::query()->count())->toBe(0);
});

test('le nombre de requêtes ne dépend pas du nombre de cibles du lot', function (): void {
    $requetes = function (int $cibles): int {
        CompanyValuation::query()->delete();
        FinancialData::query()->delete();
        Company::query()->delete();

        for ($i = 0; $i < $cibles; $i++) {
            $entreprise = uneCibleAValoriser(['tranche_effectif' => '12']);
            desComptesAValoriser($entreprise, '2025-12-31', ['revenue' => 1_000_000, 'profit' => 100_000]);
        }

        DB::enableQueryLog();
        DB::flushQueryLog();
        lancerLaValorisation();
        $nombre = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $nombre;
    };

    expect($requetes(12))->toBe($requetes(3));
});

test('une tâche interrompue reprend à sa phase, sans relire les précédentes', function (): void {
    $entreprise = uneCibleAValoriser(['tranche_effectif' => '12']);
    TacheAvancement::query()->create(['tache' => 'scores:valoriser', 'position' => 'sorties:0']);

    lancerLaValorisation();
    expect(CompanyValuation::query()->count())->toBe(0);

    lancerLaValorisation();
    expect(laValorisationDe($entreprise->siren))->not->toBeNull()
        ->and(TacheAvancement::query()->where('tache', 'scores:valoriser')->value('position'))->toBeNull();
});

test('la tâche est hors de la chaîne de nuit', function (): void {
    expect(resolve(Valoriser::class)->chaine())->toBeNull();
});
