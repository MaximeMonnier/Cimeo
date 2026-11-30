<?php

use App\Domaines\Commun\AppelsExternes\Annuaire\ChercherEntreprises;
use App\Models\Company;
use App\Models\EnrichmentLog;
use App\Models\User;
use App\Services\JalScraperService;
use App\Services\MaNews\MaNewsWatcherService;
use App\Services\SirenResolverService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Mockery\MockInterface;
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

test('enrich:annuaire passe à l\'entreprise suivante sur un refus de la demande', function (int $statut): void {
    Company::factory()->count(2)->create();
    sansReconnexion();
    $client = MockClient::global([ChercherEntreprises::class => MockResponse::make(['erreur' => 'requête invalide'], $statut)]);

    $this->artisan('enrich:annuaire')->assertSuccessful();

    $client->assertSentCount(2);
    expect(EnrichmentLog::where('status', 'failed')->count())->toBe(2);
})->with(['400' => 400, '404' => 404]);

test('listings:resolve-sirens s\'arrête au premier refus réseau et sort en échec, sans chercher l\'annonce suivante', function (): void {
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

    $this->artisan('listings:resolve-sirens', ['--source' => 'jal'])->assertFailed();

    expect(array_unique($textes))->toBe(['BOULANGERIE DUPONT']);
});

test('une panne de la recherche d\'entreprises rend un 503 à chaque page qui l\'appelle', function (string $methode, Closure $adresse): void {
    $entreprise = Company::factory()->create(['siren' => '552100554']);
    annuaireCoupe();

    $this->actingAs(User::factory()->create())
        ->json($methode, $adresse($entreprise))
        ->assertStatus(503)
        ->assertJsonPath('message', ChercherEntreprises::MESSAGE_PANNE);
})->with([
    'Mes données' => ['POST', fn (Company $entreprise): string => "/api/companies/{$entreprise->siren}/enrich/annuaire"],
    'module vendeur' => ['POST', fn (Company $entreprise): string => "/api/module-vendeur/vendeurs/{$entreprise->siren}/enrich/annuaire"],
    'recherche par SIREN, hors base' => ['GET', fn (Company $entreprise): string => '/api/lookup?q=356000000'],
]);

test('après une panne, la résolution par nom ne rappelle plus le service et la garde', function (): void {
    $textes = [];
    annuaireCoupe($textes);
    $resolveur = app(SirenResolverService::class);

    expect($resolveur->resolve('BOULANGERIE DUPONT', 'Lyon', '69'))->toBeNull()
        ->and($resolveur->resolve('GARAGE MARTIN', 'Lyon', '69'))->toBeNull()
        ->and($textes)->toBe(array_fill(0, 3, 'BOULANGERIE DUPONT'))
        ->and($resolveur->panne()?->motif)->toBe('réseau')
        ->and(app(SirenResolverService::class))->toBe($resolveur);
});

test('un refus de la demande n\'est pas une panne : la résolution suivante part', function (): void {
    $client = MockClient::global([ChercherEntreprises::class => MockResponse::make(['erreur' => 'requête invalide'], 400)]);
    $resolveur = app(SirenResolverService::class);

    $resolveur->resolve('BOULANGERIE DUPONT', 'Lyon', '69');
    $resolveur->resolve('GARAGE MARTIN', 'Lyon', '69');

    $client->assertSentCount(2);
    expect($resolveur->panne())->toBeNull();
});

test('listings:scrape et ma:watch-rss collectent jusqu\'au bout et sortent en échec après une panne de la recherche', function (string $commande, string $collecteur, array $stats): void {
    annuaireCoupe();
    $this->mock($collecteur, function (MockInterface $mock) use ($stats): void {
        $mock->shouldReceive('watch')->once()->andReturnUsing(function () use ($stats): array {
            app(SirenResolverService::class)->resolve('BOULANGERIE DUPONT', 'Lyon', '69');

            return $stats;
        });
        $mock->shouldReceive('availableSources')->andReturn(['latribune']);
    });

    $this->artisan($commande)->assertFailed();
})->with([
    'annonces' => ['listings:scrape --source=jal', JalScraperService::class, ['inserted' => 2, 'updated' => 0, 'resolved' => 0, 'errors' => 0]],
    'veille presse' => ['ma:watch-rss --skip-claude', MaNewsWatcherService::class, ['inserted' => 2, 'updated' => 0, 'claude_processed' => 0, 'siren_resolved' => 0, 'errors' => 0]],
]);

test('la recherche d\'entreprises est déclarée sous le frontal de data.gouv.fr, comme ses voisins', function (): void {
    foreach (['datagouv', 'datagouv_fichiers', 'ban', 'annuaire'] as $service) {
        expect(config("appels_externes.services.{$service}.frontal"))->toBe('datagouv', $service);
    }
});
