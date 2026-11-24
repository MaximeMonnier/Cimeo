<?php

use App\Domaines\Commun\AppelsExternes\Annuaire\ChercherEntreprises;
use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Models\Company;
use App\Models\EnrichmentLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

/*
 * L'ancien code appelle la recherche d'entreprises par la porte (#485) : une panne arrête la
 * tâche au premier appel, au lieu de rappeler le service pour chaque entreprise.
 */

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Sleep::fake();
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * Chaque envoi échoue comme une connexion refusée ; `$textes` reçoit le texte cherché de chacun.
 *
 * @param  list<string>  $textes
 */
function annuaireCoupe(array &$textes = []): void
{
    MockClient::global([ChercherEntreprises::class => function (PendingRequest $envoi) use (&$textes): MockResponse {
        $textes[] = (string) $envoi->query()->get('q');

        return MockResponse::make()->throw(
            fn (PendingRequest $attente): FatalRequestException => new FatalRequestException(new RuntimeException('Connection refused'), $attente)
        );
    }]);
}

/** `enrich:annuaire` se reconnecte à chaque paquet : hors de la transaction du test, il ne verrait plus ses lignes. */
function sansReconnexion(): void
{
    DB::partialMock()->shouldReceive('reconnect')->andReturnNull();
}

test('enrich:annuaire s\'arrête au premier refus réseau, sans appeler l\'entreprise suivante', function (): void {
    [$premiere, $seconde] = Company::factory()->count(2)->create()->sortBy('id')->values()->all();
    sansReconnexion();
    $textes = [];
    annuaireCoupe($textes);

    $this->artisan('enrich:annuaire')->assertFailed();

    expect(array_unique($textes))->toBe([$premiere->siren])
        ->and(EnrichmentLog::where('company_id', $seconde->id)->exists())->toBeFalse();
});

test('enrich:annuaire passe à l\'entreprise suivante sur un refus de la demande', function (): void {
    Company::factory()->count(2)->create();
    sansReconnexion();
    $client = MockClient::global([ChercherEntreprises::class => MockResponse::make(['erreur' => 'requête invalide'], 400)]);

    $this->artisan('enrich:annuaire')->assertSuccessful();

    $client->assertSentCount(2);
});

test('listings:resolve-sirens s\'arrête au premier refus réseau, sans chercher l\'annonce suivante', function (): void {
    foreach (['BOULANGERIE DUPONT', 'GARAGE MARTIN'] as $rang => $titre) {
        DB::table('listings')->insert([
            'source' => 'jal',
            'external_id' => "annonce-{$rang}",
            'url' => "https://annonces.test/{$rang}",
            'titre' => $titre,
            'commune' => 'Lyon',
            'departement' => '69',
            'is_active' => true,
        ]);
    }
    $textes = [];
    annuaireCoupe($textes);

    expect(fn () => $this->artisan('listings:resolve-sirens', ['--source' => 'jal'])->run())
        ->toThrow(fn (EchecAppelExterne $echec) => expect($echec->motif)->toBe('réseau'));

    expect(array_unique($textes))->toBe(['BOULANGERIE DUPONT']);
});

test('une panne de la recherche d\'entreprises rend un 503 à la page, sans enrichir', function (): void {
    $entreprise = Company::factory()->create();
    annuaireCoupe();

    $this->actingAs(User::factory()->create())
        ->postJson("/api/companies/{$entreprise->siren}/enrich/annuaire")
        ->assertStatus(503)
        ->assertJsonPath('message', ChercherEntreprises::MESSAGE_PANNE);
});

test('la recherche d\'entreprises est déclarée sous le frontal de data.gouv.fr, comme ses voisins', function (): void {
    foreach (['datagouv', 'datagouv_fichiers', 'ban', 'annuaire'] as $service) {
        expect(config("appels_externes.services.{$service}.frontal"))->toBe('datagouv', $service);
    }
});
