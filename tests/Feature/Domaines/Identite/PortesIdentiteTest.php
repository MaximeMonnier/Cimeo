<?php

use App\Domaines\Commun\AppelsExternes\Insee\LireEtablissement;
use App\Domaines\Commun\AppelsExternes\Insee\LireUniteLegale;
use App\Http\Integrations\AnnuaireEntreprises\Requests\GetCompanyRequest;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Sleep;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Support\InseePayload;

/*
 * Écrans branchés sur les portes du domaine de l'identité (ADR-013) : réponses seules (statut,
 * page, JSON) ; les effets en base sont prouvés par les tests du domaine.
 */

uses(RefreshDatabase::class);

const SIREN_CLE_FAUSSE = '552100555';

beforeEach(function (): void {
    Date::setTestNow('2026-11-21 10:00:00');
    Sleep::fake(syncWithCarbon: true);
    config(['services.insee.cle' => 'cle-de-test']);
    $this->actingAs(User::factory()->create());
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

function portesInseeConnait(): void
{
    MockClient::global([
        LireUniteLegale::class => MockResponse::make(InseePayload::uniteLegale()),
        LireEtablissement::class => MockResponse::make(InseePayload::etablissement()),
        GetCompanyRequest::class => MockResponse::make(['results' => []]),
    ]);
}

function portesInseeRepondAvec(int $statut): void
{
    MockClient::global([
        LireUniteLegale::class => MockResponse::make(InseePayload::erreur($statut, 'Erreur'), $statut),
    ]);
}

test('la fiche d\'un SIREN absent est rendue', function (): void {
    portesInseeConnait();

    $this->get('/entreprise/'.InseePayload::SIREN)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('EntrepriseDetails')
            ->where('company.siren', InseePayload::SIREN)
            ->where('company.name', 'EPICERIE DU PORT'));
});

test('la fiche d\'un SIREN inconnu de l\'INSEE répond 404', function (): void {
    portesInseeRepondAvec(404);

    $this->get('/entreprise/'.InseePayload::SIREN)->assertNotFound();
});

test('la fiche d\'un SIREN à clé fausse répond 404', function (): void {
    $this->get('/entreprise/'.SIREN_CLE_FAUSSE)->assertNotFound();
});

test('la fiche répond 503 quand l\'INSEE ne répond pas', function (): void {
    portesInseeRepondAvec(500);

    $this->get('/entreprise/'.InseePayload::SIREN)->assertStatus(503);
});

test('l\'ajout d\'un SIREN absent répond aux mêmes clés', function (): void {
    portesInseeConnait();

    $this->postJson('/api/lookup/add', ['siren' => InseePayload::SIREN])
        ->assertOk()
        ->assertJsonPath('message', 'Entreprise ajoutée au suivi.')
        ->assertJsonPath('already_exists', false)
        ->assertJsonPath('queued', false)
        ->assertJsonPath('in_db', true)
        ->assertJsonPath('siren', InseePayload::SIREN)
        ->assertJsonPath('company.siren', InseePayload::SIREN)
        ->assertJsonPath('company.source', 'manual');
});

test('le ré-ajout d\'une entreprise retirée réussit', function (): void {
    Company::factory()->create(['siren' => InseePayload::SIREN, 'source' => 'manual'])->delete();

    $this->postJson('/api/lookup/add', ['siren' => InseePayload::SIREN])
        ->assertOk()
        ->assertJsonPath('already_exists', false)
        ->assertJsonPath('company.siren', InseePayload::SIREN)
        ->assertJsonPath('company.source', 'manual');
});

test('l\'ajout d\'une entreprise déjà présente la promeut en manual', function (): void {
    Company::factory()->create(['siren' => InseePayload::SIREN, 'source' => 'bodacc']);

    $this->postJson('/api/lookup/add', ['siren' => InseePayload::SIREN])
        ->assertOk()
        ->assertJsonPath('already_exists', true)
        ->assertJsonPath('company.source', 'manual');
});

test('l\'ajout d\'un SIREN inconnu de l\'INSEE répond 404', function (): void {
    portesInseeRepondAvec(404);

    $this->postJson('/api/lookup/add', ['siren' => InseePayload::SIREN])
        ->assertNotFound()
        ->assertJsonPath('message', 'SIREN inconnu de l\'INSEE.');
});

test('l\'ajout répond 503 quand l\'INSEE ne répond pas', function (): void {
    portesInseeRepondAvec(500);

    $this->postJson('/api/lookup/add', ['siren' => InseePayload::SIREN])
        ->assertStatus(503)
        ->assertJsonPath('message', 'L\'INSEE ne répond pas, réessayez plus tard.');
});

test('le retrait du suivi réussit', function (): void {
    Company::factory()->create(['siren' => InseePayload::SIREN, 'source' => 'manual', 'is_target' => false]);

    $this->deleteJson('/api/companies/'.InseePayload::SIREN.'/untrack')->assertOk();
});

test('l\'enrichissement Annuaire du module Vendeur d\'un SIREN absent réussit', function (): void {
    portesInseeConnait();

    $this->postJson('/api/module-vendeur/vendeurs/'.InseePayload::SIREN.'/enrich/annuaire')->assertOk();
});

test('l\'enrichissement Annuaire du module Vendeur d\'un SIREN inconnu de l\'INSEE répond 404', function (): void {
    portesInseeRepondAvec(404);

    $this->postJson('/api/module-vendeur/vendeurs/'.InseePayload::SIREN.'/enrich/annuaire')->assertNotFound();
});

test('l\'enrichissement du module Vendeur répond 503 quand l\'INSEE ne répond pas', function (string $source): void {
    portesInseeRepondAvec(500);

    $this->postJson('/api/module-vendeur/vendeurs/'.InseePayload::SIREN.'/enrich/'.$source)
        ->assertStatus(503)
        ->assertJsonPath('message', 'L\'INSEE ne répond pas, réessayez plus tard.');
})->with(['annuaire', 'infogreffe']);

test('l\'enrichissement Infogreffe du module Vendeur d\'un SIREN inconnu de l\'INSEE répond 404', function (): void {
    portesInseeRepondAvec(404);

    $this->postJson('/api/module-vendeur/vendeurs/'.InseePayload::SIREN.'/enrich/infogreffe')->assertNotFound();
});

test('le bouton « Enrichir SIRENE » de la fiche cession réussit', function (): void {
    portesInseeConnait();

    $this->postJson('/api/module-cessions/cessions/'.InseePayload::SIREN.'/enrich/sirene')
        ->assertOk()
        ->assertJsonPath('message', 'Enrichissement SIRENE effectué.');
});

test('le bouton « Enrichir SIRENE » d\'un SIREN inconnu de l\'INSEE répond 404', function (): void {
    portesInseeRepondAvec(404);

    $this->postJson('/api/module-cessions/cessions/'.InseePayload::SIREN.'/enrich/sirene')
        ->assertNotFound()
        ->assertJsonPath('message', 'SIREN inconnu de l\'INSEE.');
});

test('les routes de l\'ancien code qu\'aucun écran n\'appelle répondent 404', function (string $methode, string $chemin): void {
    Company::factory()->create(['siren' => InseePayload::SIREN]);

    $this->json($methode, $chemin, ['siren' => InseePayload::SIREN])->assertNotFound();
})->with([
    'GET /api/companies/{siren}' => ['GET', '/api/companies/'.InseePayload::SIREN],
    'POST /companies/{siren}/sync' => ['POST', '/companies/'.InseePayload::SIREN.'/sync'],
    'POST /companies/search' => ['POST', '/companies/search'],
]);
