<?php

use App\Domaines\Commun\AppelsExternes\Annuaire\ChercherEntreprises;
use App\Domaines\Commun\AppelsExternes\Rne\LireEntreprise;
use App\Domaines\Commun\AppelsExternes\Rne\SeConnecter;
use App\Models\BodaccScan;
use App\Models\Company;
use App\Models\CompanyOfficer;
use App\Models\User;
use App\Services\JalScraperService;
use App\Services\MaNews\MaNewsWatcherService;
use App\Services\SirenResolverService;
use App\Support\TrancheEffectif;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Mockery\MockInterface;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Tests\Support\RnePayload;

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

test('la recherche par SIREN hors base rend l\'entreprise de la recherche d\'entreprises, effectif approché comme pour une entreprise suivie', function (): void {
    MockClient::global([ChercherEntreprises::class => MockResponse::make(['results' => [[
        'siren' => '356000000',
        'nom_complet' => 'LA POSTE',
        'etat_administratif' => 'A',
        'tranche_effectif_salarie' => '11',
        'siege' => ['activite_principale' => '53.10Z', 'libelle_commune' => 'PARIS'],
    ]]])]);

    $this->actingAs(User::factory()->create())
        ->getJson('/api/lookup?q=356000000')
        ->assertOk()
        ->assertJsonPath('source', 'annuaire')
        ->assertJsonPath('results.0.name', 'LA POSTE')
        ->assertJsonPath('results.0.health_status', 'healthy')
        ->assertJsonPath('results.0.effectifs', TrancheEffectif::approxHeadcount('11'));
});

test('la recherche par SIREN hors base, sur un refus de la demande, dit l\'entreprise introuvable', function (): void {
    MockClient::global([ChercherEntreprises::class => MockResponse::make(['erreur' => 'requête invalide'], 400)]);

    $this->actingAs(User::factory()->create())
        ->getJson('/api/lookup?q=356000000')
        ->assertOk()
        ->assertJsonPath('source', 'not_found');
});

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
    'recherche par SIREN, hors base' => ['GET', fn (Company $entreprise): string => '/api/lookup?q=356000000'],
]);

test('route dirigeants : une panne de la recherche d\'entreprises après une fiche du RNE sans mandat rend un 503', function (string $route): void {
    config(['services.inpi.username' => 'identifiant-de-test', 'services.inpi.password' => 'mot-de-passe-de-test']);
    MockClient::global([
        SeConnecter::class => MockResponse::make(['token' => 'jeton-de-test']),
        LireEntreprise::class => MockResponse::make(RnePayload::fiche([])),
        ChercherEntreprises::class => MockResponse::make(['erreur' => 'indisponible'], 503),
    ]);

    $this->actingAs(User::factory()->create())
        ->postJson($route)
        ->assertStatus(503)
        ->assertJsonPath('message', ChercherEntreprises::MESSAGE_PANNE);
})->with([
    'fiche entreprise' => '/api/companies/552100554/dirigeants',
    'fiche vendeur' => '/api/module-vendeur/vendeurs/552100554/dirigeants',
    'fiche cession' => '/api/module-cessions/cessions/552100554/dirigeants',
]);

test('une entreprise à ville connue sans mandat n\'est pas dite faite, un mandat lu par le nouveau code la dit faite', function (string $fiche): void {
    $entreprise = Company::factory()->create(['siren' => '552100554', 'city' => 'Lyon']);
    BodaccScan::factory()->create(['siren' => '552100554', 'type_annonce' => 'modification']);
    CompanyOfficer::factory()->create(['siren' => '552100554', 'company_id' => $entreprise->id, 'source' => 'annuaire', 'dirigeants_maj_le' => null]);
    $this->actingAs(User::factory()->create());
    $lusLe = fn (): ?string => match ($fiche) {
        'entreprise' => $this->getJson("/api/companies/{$entreprise->id}/enrichment")->json('enrichment_stats.dirigeants_lus_le'),
        'vendeur' => $this->get('/module-vendeur/vendeurs/552100554')->viewData('page')['props']['vendeur']['dirigeants_lus_le'],
        'cession' => $this->get('/module-cessions/cessions/552100554')->viewData('page')['props']['cession']['dirigeants_lus_le'],
    };

    expect($lusLe())->toBeNull();

    CompanyOfficer::factory()->create(['siren' => '552100554', 'company_id' => $entreprise->id, 'source' => 'rne', 'dirigeants_source' => 'rne', 'dirigeants_maj_le' => '2026-11-29 10:00:00']);

    expect($lusLe())->toBe('2026-11-29 10:00:00');
})->with(['entreprise', 'vendeur', 'cession']);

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
