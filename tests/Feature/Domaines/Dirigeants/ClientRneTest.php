<?php

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Domaines\Commun\AppelsExternes\Rne\ClientRne;
use App\Domaines\Commun\AppelsExternes\Rne\CoupureRne;
use App\Domaines\Commun\AppelsExternes\Rne\RneConnecteur;
use App\Domaines\Commun\AppelsExternes\Rne\SeConnecter;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Support\RneMock;
use Tests\Support\RnePayload;

/**
 * Client du RNE (ADR-015, R80) : le jeton reste dans l'objet, un 401 reconnecte, un second 401 coupe.
 */
beforeEach(function (): void {
    Date::setTestNow('2026-11-29 10:00:00');
    Sleep::fake(syncWithCarbon: true);
    config(['services.inpi.username' => 'identifiant-de-test', 'services.inpi.password' => 'mot-de-passe-de-test']);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

function clientRne(): ClientRne
{
    return app(ClientRne::class);
}

test('la fiche rendue est la réponse entière, lue avec le jeton de la connexion', function (): void {
    RneMock::repond(['jeton-1'], MockResponse::make(RnePayload::fiche()));

    $fiche = clientRne()->fiche(RnePayload::SIREN);

    expect($fiche['formality']['content']['personneMorale']['identite']['description']['montantCapital'])->toBe(10000)
        ->and(RneMock::jetonsEnvoyes())->toBe(['Bearer jeton-1'])
        ->and(RneMock::sirenLus())->toBe([RnePayload::SIREN]);
});

test('la connexion envoie l\'identifiant et le mot de passe de la configuration', function (): void {
    RneMock::repond(['jeton-1'], MockResponse::make(RnePayload::fiche()));

    clientRne()->fiche(RnePayload::SIREN);

    MockClient::getGlobal()->assertSent(fn ($requete): bool => $requete instanceof SeConnecter
        && $requete->body()->all() === ['username' => 'identifiant-de-test', 'password' => 'mot-de-passe-de-test']);
});

test('le jeton sert pour tout le passage : une seule connexion pour plusieurs fiches', function (): void {
    RneMock::repond(['jeton-1'], MockResponse::make(RnePayload::fiche()), MockResponse::make(RnePayload::fiche()));

    $client = clientRne();
    $client->fiche(RnePayload::SIREN);
    $client->fiche('732829320');

    expect(RneMock::connexions())->toBe(1)
        ->and(RneMock::jetonsEnvoyes())->toBe(['Bearer jeton-1', 'Bearer jeton-1']);
});

test('le jeton ne survit pas au client : ni en cache ni en base, un nouveau client se reconnecte', function (): void {
    RneMock::repond(['jeton-secret-1', 'jeton-secret-2'], MockResponse::make(RnePayload::fiche()), MockResponse::make(RnePayload::fiche()));
    // Toute requête envoyée à la base pendant les deux lectures, avec ses valeurs liées.
    $requetes = [];
    DB::listen(function (QueryExecuted $requete) use (&$requetes): void {
        $requetes[] = $requete->sql.' '.serialize($requete->bindings);
    });

    (new ClientRne(app(Porte::class)))->fiche(RnePayload::SIREN);
    (new ClientRne(app(Porte::class)))->fiche(RnePayload::SIREN);

    // Le magasin du cache en test est en mémoire : tout ce qu'il garde se lit par réflexion.
    $contenuDuCache = (new ReflectionProperty(Cache::getStore(), 'storage'))->getValue(Cache::getStore());

    expect(RneMock::connexions())->toBe(2)
        ->and(RneMock::jetonsEnvoyes())->toBe(['Bearer jeton-secret-1', 'Bearer jeton-secret-2'])
        ->and(Cache::get('inpi_jwt_token'))->toBeNull()
        ->and(serialize($contenuDuCache))->not->toContain('jeton-secret')
        ->and(implode("\n", $requetes))->not->toContain('jeton-secret');
});

test('un SIREN que le RNE ignore rend null, sans échec', function (): void {
    RneMock::repond(['jeton-1'], MockResponse::make([], 404));

    expect(clientRne()->fiche(RnePayload::SIREN))->toBeNull();
});

test('un 401 reconnecte et relit la fiche avec le nouveau jeton', function (): void {
    RneMock::repond(['jeton-1', 'jeton-2'], MockResponse::make([], 401), MockResponse::make(RnePayload::fiche()));

    $fiche = clientRne()->fiche(RnePayload::SIREN);

    expect($fiche)->not->toBeNull()
        ->and(RneMock::connexions())->toBe(2)
        ->and(RneMock::jetonsEnvoyes())->toBe(['Bearer jeton-1', 'Bearer jeton-2']);
});

test('un second 401 après la reconnexion lève la coupure', function (): void {
    RneMock::repond(['jeton-1', 'jeton-2'], MockResponse::make([], 401));

    expect(fn () => clientRne()->fiche(RnePayload::SIREN))->toThrow(CoupureRne::class)
        ->and(RneMock::connexions())->toBe(2)
        ->and(RneMock::sirenLus())->toHaveCount(2);
});

test('une connexion refusée lève la coupure, sans lire de fiche', function (int $statut): void {
    MockClient::global([SeConnecter::class => MockResponse::make(['message' => 'refusé'], $statut)]);

    expect(fn () => clientRne()->fiche(RnePayload::SIREN))->toThrow(CoupureRne::class)
        ->and(RneMock::sirenLus())->toBe([]);
})->with([401, 403]);

test('une connexion en panne est un échec d\'appel, pas une coupure', function (): void {
    MockClient::global([SeConnecter::class => MockResponse::make([], 503)]);

    $erreur = null;

    try {
        clientRne()->fiche(RnePayload::SIREN);
    } catch (Throwable $attrapee) {
        $erreur = $attrapee;
    }

    expect($erreur)->toBeInstanceOf(EchecAppelExterne::class)
        ->and($erreur->estUnePanne())->toBeTrue();
});

test('une connexion sans jeton est un échec', function (array $corps): void {
    MockClient::global([SeConnecter::class => MockResponse::make($corps)]);

    expect(fn () => clientRne()->fiche(RnePayload::SIREN))->toThrow(EchecAppelExterne::class);
})->with([
    'jeton vide' => [['token' => '']],
    'jeton absent' => [['autre' => 'x']],
]);

test('une réponse sans formality.content est un échec, jamais une fiche vide', function (): void {
    RneMock::repond(['jeton-1'], MockResponse::make(['siren' => RnePayload::SIREN]));

    expect(fn () => clientRne()->fiche(RnePayload::SIREN))->toThrow(EchecAppelExterne::class, 'mal formée');
});

test('un refus autre que 401 et 404 est un échec, sans reconnexion', function (int $statut): void {
    RneMock::repond(['jeton-1'], MockResponse::make([], $statut));

    expect(fn () => clientRne()->fiche(RnePayload::SIREN))->toThrow(EchecAppelExterne::class)
        ->and(RneMock::connexions())->toBe(1);
})->with([400, 403, 429]);

test('le connecteur force l\'IPv4 et prend le proxy de la configuration', function (): void {
    config(['services.inpi.proxy' => null]);
    $sansProxy = (new RneConnecteur)->config()->all();

    config(['services.inpi.proxy' => 'socks5://proxy:1080']);
    $avecProxy = (new RneConnecteur)->config()->all();

    expect($sansProxy)->toMatchArray(['force_ip_resolve' => 'v4'])
        ->and($sansProxy)->not->toHaveKey('proxy')
        ->and($avecProxy)->toMatchArray(['force_ip_resolve' => 'v4', 'proxy' => 'socks5://proxy:1080']);
});

test('le service rne tient sous la coupure de l\'INPI', function (): void {
    expect(config('appels_externes.services.rne'))->toBe(['par_minute' => 30, 'envois' => 2, 'pause_ms' => 2000]);
});
