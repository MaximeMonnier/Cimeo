<?php

use App\Models\Company;
use App\Models\OpportunityScore;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Carte d'accueil, écran gardé (ADR-013) : cercles, filtre et ligne des reprises lisent le
 * département stocké par le domaine de l'identité, avec repli sur le code postal tant qu'il est
 * vide ; la forme juridique s'affiche en libellé.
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

test('un département vide se replie sur le code postal dans le cercle, le filtre et la ligne', function (): void {
    $sansDepartement = reprise(['postal_code' => '97133', 'departement' => null]);

    $this->get('/')->assertInertia(fn (Assert $page) => expect(cerclesDeLaCarte($page))->toBe(['971' => 1]));

    $lignes = lignesDuTableau($this, ['departements' => ['971']]);

    expect(array_column($lignes, 'siren'))->toBe([$sansDepartement->siren])
        ->and(array_column($lignes, 'dept'))->toBe(['971']);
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
        reprise(['postal_code' => '97200', 'departement' => null]),
    ];
    $paris = reprise(['postal_code' => '75002', 'departement' => '75']);

    foreach ([...$outreMer, $paris] as $entreprise) {
        OpportunityScore::factory()->create(['company_id' => $entreprise->id]);
    }

    $sirens = collect($this->getJson('/api/opportunites?'.http_build_query(['departments' => ['97']]))->assertOk()->json('data'))
        ->pluck('siren')->sort()->values()->all();

    expect($sirens)->toBe(collect($outreMer)->pluck('siren')->sort()->values()->all());
});
