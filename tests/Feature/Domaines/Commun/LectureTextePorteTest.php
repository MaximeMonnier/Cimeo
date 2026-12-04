<?php

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Support\AppelsExternes\LireEssai;
use Tests\Support\AppelsExternes\ServiceEssaiConnector;

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-04 10:00:00');
    Sleep::fake(syncWithCarbon: true);
    config(['appels_externes.services.essai' => ['par_minute' => 1000, 'envois' => 3, 'pause_ms' => 100]]);
});

function pageEssai(string $corps = '<html><h1>Fiche</h1></html>', int $statut = 200, array $entetes = ['Content-Type' => 'text/html; charset=UTF-8']): MockResponse
{
    return MockResponse::make($corps, $statut, $entetes);
}

function lireTexteDuServiceEssai(MockClient $client): ?string
{
    return app(Porte::class)->lireTexte('essai', (new ServiceEssaiConnector)->withMockClient($client), new LireEssai, ['text/html', 'application/xml']);
}

test('un 200 au type accepté rend le corps, paramètres du type ignorés', function (): void {
    expect(lireTexteDuServiceEssai(new MockClient([pageEssai()])))->toBe('<html><h1>Fiche</h1></html>');
});

test('un statut introuvable rend null, en un seul envoi', function (): void {
    $client = new MockClient([pageEssai('absente', 404)]);

    expect(lireTexteDuServiceEssai($client))->toBeNull();
    $client->assertSentCount(1);
});

test('un 503 puis un 200 est relancé, chaque essai passant par la limite', function (): void {
    $client = new MockClient([pageEssai('panne', 503), pageEssai()]);

    expect(lireTexteDuServiceEssai($client))->toBe('<html><h1>Fiche</h1></html>');
    $client->assertSentCount(2);
    expect(RateLimiter::attempts('appels-externes:essai'))->toBe(2);
});

test('une page refusée, d\'un autre type ou vide est un échec, jamais un texte vide', function (MockResponse $reponse, int $statut, string $motif): void {
    expect(fn () => lireTexteDuServiceEssai(new MockClient([$reponse])))
        ->toThrow(function (EchecAppelExterne $echec) use ($statut, $motif): void {
            expect($echec->motif)->toBe($motif)
                ->and($echec->statut)->toBe($statut)
                ->and($echec->service)->toBe('essai');
        });
})->with([
    'refusée' => fn (): array => [pageEssai('interdit', 403), 403, 'refusée'],
    'type non accepté' => fn (): array => [pageEssai('{"a":1}', 200, ['Content-Type' => 'application/json']), 200, 'type non accepté'],
    'sans type' => fn (): array => [pageEssai(entetes: []), 200, 'type non accepté'],
    'corps vide' => fn (): array => [pageEssai("  \n"), 200, 'vide'],
]);

test('une liste de types vide est refusée avant tout envoi', function (): void {
    $client = new MockClient([pageEssai()]);

    expect(fn () => app(Porte::class)->lireTexte('essai', (new ServiceEssaiConnector)->withMockClient($client), new LireEssai, []))
        ->toThrow(LogicException::class);
    $client->assertNothingSent();
});
