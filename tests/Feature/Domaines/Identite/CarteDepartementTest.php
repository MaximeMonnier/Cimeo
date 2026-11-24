<?php

use App\Models\Company;
use App\Models\OpportunityScore;
use App\Models\SireneEntreprise;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Carte d'accueil, écran gardé (ADR-013) : cercles, filtre et ligne des reprises lisent le
 * département stocké par le domaine de l'identité, sans repli sur le code postal ; la forme
 * juridique s'affiche en libellé.
 */

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->actingAs(User::factory()->create());
});

/** @param  array<string, mixed>  $colonnes */
function reprise(array $colonnes): Company
{
    return Company::factory()->create($colonnes + ['is_target' => true, 'deleted_at' => null]);
}

/** @return array<string, int> nombre de reprises par cercle de département */
function cerclesDeLaCarte(Assert $page): array
{
    $cercles = [];

    foreach ($page->toArray()['props']['layers']['opportunites'] as $ligne) {
        $cercles[$ligne['department']] = ($cercles[$ligne['department']] ?? 0) + $ligne['count'];
    }

    ksort($cercles, SORT_STRING);

    return $cercles;
}

/**
 * @param  array<string, mixed>  $parametres
 * @return list<array<string, mixed>> lignes du tableau des reprises
 */
function lignesDuTableau(mixed $test, array $parametres = []): array
{
    $lignes = [];

    $test->get('/?'.http_build_query(['tabs' => ['opportunites']] + $parametres))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$lignes): void {
            $page->reloadOnly('tableData', function (Assert $rechargee) use (&$lignes): void {
                $lignes = $rechargee->toArray()['props']['tableData']['rows'];
            });
        });

    return $lignes;
}

test('Saint-Barthélemy (97133) est dans le cercle 977', function (): void {
    reprise(['postal_code' => '97133', 'departement' => '977']);

    $this->get('/')->assertInertia(fn (Assert $page) => expect(cerclesDeLaCarte($page))->toBe(['977' => 1]));
});

test('le filtre 977 garde Saint-Barthélemy et laisse la Guadeloupe', function (): void {
    $barthelemy = reprise(['postal_code' => '97133', 'departement' => '977']);
    reprise(['postal_code' => '97110', 'departement' => '971']);

    expect(array_column(lignesDuTableau($this, ['departements' => ['977']]), 'siren'))->toBe([$barthelemy->siren]);
});

test('la ligne de Saint-Barthélemy porte le département 977', function (): void {
    reprise(['postal_code' => '97133', 'departement' => '977']);

    expect(array_column(lignesDuTableau($this), 'dept'))->toBe(['977']);
});

test('un département vide ne se déduit plus du code postal : ni cercle, ni filtre, ni ligne placée', function (): void {
    $sansDepartement = reprise(['postal_code' => '97133', 'departement' => null]);

    $this->get('/')->assertInertia(fn (Assert $page) => expect(cerclesDeLaCarte($page))->toBe([]));

    expect(array_column(lignesDuTableau($this, ['departements' => ['971']]), 'siren'))->toBe([])
        ->and(array_column(lignesDuTableau($this), 'dept'))->toBe([null])
        ->and(array_column(lignesDuTableau($this), 'siren'))->toBe([$sansDepartement->siren]);
});

test('un département `%` est ignoré par le filtre', function (): void {
    $paris = reprise(['postal_code' => '75002', 'departement' => '75']);
    reprise(['postal_code' => '13002', 'departement' => '13']);

    expect(array_column(lignesDuTableau($this, ['departements' => ['%', '75']]), 'siren'))->toBe([$paris->siren]);
});

test('une reprise sans code postal mais au département connu est dans son cercle', function (): void {
    reprise(['postal_code' => null, 'departement' => '13']);

    $this->get('/')->assertInertia(fn (Assert $page) => expect(cerclesDeLaCarte($page))->toBe(['13' => 1]));
});

test('la forme juridique 5710 s\'affiche « SAS »', function (): void {
    reprise(['postal_code' => '75002', 'departement' => '75', 'legal_form' => '5710']);

    expect(array_column(lignesDuTableau($this), 'legal_form'))->toBe(['SAS']);
});

test('le département 97 de la liste d\'Opportunités garde tout l\'outre-mer', function (): void {
    $outreMer = [
        reprise(['postal_code' => '97110', 'departement' => '971']),
        reprise(['postal_code' => '97133', 'departement' => '977']),
    ];
    $paris = reprise(['postal_code' => '75002', 'departement' => '75']);

    foreach ([...$outreMer, $paris] as $entreprise) {
        OpportunityScore::factory()->create(['company_id' => $entreprise->id]);
    }

    $sirens = collect($this->getJson('/api/opportunites?'.http_build_query(['departments' => ['97']]))->assertOk()->json('data'))
        ->pluck('siren')->sort()->values()->all();

    expect($sirens)->toBe(collect($outreMer)->pluck('siren')->sort()->values()->all());
});

test('un département `%` sur la liste /entreprise ne rend pas toutes les entreprises', function (): void {
    $paris = reprise(['postal_code' => '75002', 'departement' => '75']);
    reprise(['postal_code' => '13002', 'departement' => '13']);

    $sirens = collect($this->getJson('/api/companies?'.http_build_query(['departments' => ['%', '75']]))->assertOk()->json('data'))
        ->pluck('siren')->all();

    expect($sirens)->toBe([$paris->siren]);
});

test('le filtre 977 de la liste /entreprise lit le département stocké', function (): void {
    $barthelemy = reprise(['postal_code' => '97133', 'departement' => '977']);
    reprise(['postal_code' => '97110', 'departement' => '971']);

    $sirens = collect($this->getJson('/api/companies?'.http_build_query(['departments' => ['977']]))->assertOk()->json('data'))
        ->pluck('siren')->all();

    expect($sirens)->toBe([$barthelemy->siren]);
});

/** @param  array<string, mixed>  $colonnes */
function repriseGeocodee(array $colonnes): Company
{
    $entreprise = reprise($colonnes + ['latitude' => 16.24, 'longitude' => -61.53]);
    OpportunityScore::factory()->create(['company_id' => $entreprise->id]);

    return $entreprise;
}

test('la carte Analytics ne prend pas `%` pour un joker', function (): void {
    repriseGeocodee(['postal_code' => '75002', 'departement' => '75']);

    $this->getJson('/api/analytics/companies-map?'.http_build_query(['departments' => ['%']]))
        ->assertOk()->assertJsonPath('data', []);
});

test('la carte Analytics garde la Guadeloupe sous 971 et rend son département', function (): void {
    $guadeloupe = repriseGeocodee(['postal_code' => '97110', 'departement' => '971']);
    repriseGeocodee(['postal_code' => '97133', 'departement' => '977']);

    $points = $this->getJson('/api/analytics/companies-map?'.http_build_query(['departments' => ['971']]))
        ->assertOk()->json('data');

    expect(array_column($points, 'siren'))->toBe([$guadeloupe->siren])
        ->and(array_column($points, 'departement'))->toBe(['971']);
});

/** Vendeur potentiel géocodé, non patrimonial. */
function vendeurGeocode(string $postalCode, string $departement): Company
{
    $entreprise = Company::factory()->create([
        'postal_code' => $postalCode,
        'departement' => $departement,
        'latitude' => 16.24,
        'longitude' => -61.53,
    ]);
    DB::table('vendeur_scores')->insert([
        'siren' => $entreprise->siren,
        'score' => 70,
        'level' => 'probable',
        'confidence' => 'medium',
        'details' => '{}',
        'recommendation' => '',
        'calculated_at' => now(),
    ]);
    DB::table('vendeur_potentiels')->insert(['siren' => $entreprise->siren, 'is_patrimonial' => 0]);

    return $entreprise;
}

test('la carte Vendeur ne prend pas `%` pour un joker', function (): void {
    vendeurGeocode('75002', '75');

    $this->getJson('/api/module-vendeur/companies-map?'.http_build_query(['departments' => ['%']]))
        ->assertOk()->assertJsonPath('data', []);
});

test('la carte Vendeur garde la Guadeloupe sous 971 et rend son département', function (): void {
    $guadeloupe = vendeurGeocode('97110', '971');
    vendeurGeocode('97133', '977');

    $points = $this->getJson('/api/module-vendeur/companies-map?'.http_build_query(['departments' => ['971']]))
        ->assertOk()->json('data');

    expect(array_column($points, 'siren'))->toBe([$guadeloupe->siren])
        ->and(array_column($points, 'departement'))->toBe(['971']);
});

test('la couche Marché place la Corse sous 20 et le filtre 20 la garde seule', function (): void {
    SireneEntreprise::query()->create(['siren' => '400000001', 'departement' => '20', 'date_creation' => '2011-01-01']);
    SireneEntreprise::query()->create(['siren' => '400000002', 'departement' => '75', 'date_creation' => '2012-01-01']);

    $lignes = [];
    $this->get('/?'.http_build_query(['tabs' => ['actives'], 'departements' => ['20']]))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$lignes): void {
            $page->reloadOnly('tableData', function (Assert $rechargee) use (&$lignes): void {
                $lignes = $rechargee->toArray()['props']['tableData']['rows'];
            });
        });

    expect(array_column($lignes, 'siren'))->toBe(['400000001'])
        ->and(array_column($lignes, 'dept'))->toBe(['20']);
});
