<?php

use App\Domaines\Commun\AppelsExternes\Annuaire\ChercherEntreprises;
use App\Domaines\Commun\AppelsExternes\Insee\LireEtablissement;
use App\Domaines\Commun\AppelsExternes\Insee\LireUniteLegale;
use App\Domaines\Commun\AppelsExternes\Rne\LireEntreprise;
use App\Domaines\Commun\AppelsExternes\Rne\SeConnecter;
use App\Http\Controllers\DirigeantsController;
use App\Models\Company;
use App\Models\CompanyOfficer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Sleep;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Support\InseePayload;
use Tests\Support\RnePayload;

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
        ChercherEntreprises::class => MockResponse::make(['results' => []]),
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

/**
 * Le bouton « Dirigeants » des trois fiches : le RNE, puis la Recherche d'entreprises (ADR-015).
 */
function portesRneRepond(MockResponse $fiche, MockResponse $annuaire): void
{
    config(['services.inpi.username' => 'identifiant-de-test', 'services.inpi.password' => 'mot-de-passe-de-test']);
    MockClient::global([
        SeConnecter::class => MockResponse::make(['token' => 'jeton-de-test']),
        LireEntreprise::class => $fiche,
        ChercherEntreprises::class => $annuaire,
    ]);
}

dataset('routes dirigeants', [
    'fiche entreprise' => '/api/companies/'.InseePayload::SIREN.'/dirigeants',
    'fiche vendeur' => '/api/module-vendeur/vendeurs/'.InseePayload::SIREN.'/dirigeants',
    'fiche cession' => '/api/module-cessions/cessions/'.InseePayload::SIREN.'/dirigeants',
]);

test('route dirigeants : les mandats du RNE s\'écrivent par SIREN et la fiche est dite faite', function (string $route): void {
    portesRneRepond(MockResponse::make(RnePayload::fiche([RnePayload::pouvoir('Dupont', ['Jean'], '30')])), MockResponse::make(['results' => []]));

    $this->postJson($route)
        ->assertOk()
        ->assertJsonPath('message', 'Dirigeants mis à jour.')
        ->assertJsonPath('dirigeants_lus_le', '2026-11-21 10:00:00');

    expect(CompanyOfficer::query()->where('siren', InseePayload::SIREN)->pluck('name')->all())->toBe(['Jean Dupont'])
        ->and(Company::withTrashed()->count())->toBe(0);
})->with('routes dirigeants');

test('route dirigeants : un SIREN inconnu du RNE et de la Recherche d\'entreprises répond 404', function (string $route): void {
    portesRneRepond(MockResponse::make([], 404), MockResponse::make(['results' => []]));

    $this->postJson($route)
        ->assertNotFound()
        ->assertJsonPath('message', 'SIREN inconnu du registre des dirigeants.');
})->with('routes dirigeants');

test('route dirigeants : le RNE en panne répond 503', function (string $route): void {
    portesRneRepond(MockResponse::make([], 503), MockResponse::make(['results' => []]));

    $this->postJson($route)
        ->assertStatus(503)
        ->assertJsonPath('message', DirigeantsController::MESSAGE_PANNE);
})->with('routes dirigeants');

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
    'POST /api/companies/{siren}/enrich/annuaire' => ['POST', '/api/companies/'.InseePayload::SIREN.'/enrich/annuaire'],
    'POST /api/companies/{siren}/enrich/inpi' => ['POST', '/api/companies/'.InseePayload::SIREN.'/enrich/inpi'],
    'POST /api/companies/{siren}/enrich/pappers' => ['POST', '/api/companies/'.InseePayload::SIREN.'/enrich/pappers'],
    'POST /api/companies/{siren}/enrich/infogreffe' => ['POST', '/api/companies/'.InseePayload::SIREN.'/enrich/infogreffe'],
    'POST /api/module-vendeur/vendeurs/{siren}/enrich/annuaire' => ['POST', '/api/module-vendeur/vendeurs/'.InseePayload::SIREN.'/enrich/annuaire'],
    'POST /api/module-vendeur/vendeurs/{siren}/enrich/inpi' => ['POST', '/api/module-vendeur/vendeurs/'.InseePayload::SIREN.'/enrich/inpi'],
    'POST /api/module-vendeur/vendeurs/{siren}/enrich/infogreffe' => ['POST', '/api/module-vendeur/vendeurs/'.InseePayload::SIREN.'/enrich/infogreffe'],
    'POST /api/module-cessions/cessions/{siren}/enrich/inpi' => ['POST', '/api/module-cessions/cessions/'.InseePayload::SIREN.'/enrich/inpi'],
]);
