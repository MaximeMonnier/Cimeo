<?php

use App\Domaines\Commun\AppelsExternes\Ban\GeocoderCommune;
use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

/*
 * Le géocodage des annonces appelle la BAN par la porte (#485) : il compte dans la limite du
 * frontal de data.gouv.fr, et une panne l'arrête au lieu de rappeler la BAN pour chaque annonce.
 */

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Sleep::fake();
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

function annonceAGeocoder(string $commune, string $departement): int
{
    return DB::table('listings')->insertGetId([
        'source' => 'jal',
        'external_id' => "annonce-{$commune}",
        'url' => "https://annonces.test/{$commune}",
        'commune' => $commune,
        'departement' => $departement,
        'is_active' => true,
        'date_publication' => '2026-11-20',
    ]);
}

/** @return array<string, mixed> */
function communeBan(string $citycode, float $lng, float $lat): array
{
    return ['geometry' => ['coordinates' => [$lng, $lat]], 'properties' => ['citycode' => $citycode, 'postcode' => $citycode]];
}

test('listings:geocode garde la commune du département de l\'annonce', function (): void {
    $id = annonceAGeocoder('Valence', '26');
    MockClient::global([GeocoderCommune::class => MockResponse::make(['features' => [
        communeBan('46300', -0.37, 39.47),
        communeBan('26362', 4.89, 44.93),
    ]])]);

    $this->artisan('listings:geocode')->assertSuccessful();

    expect((array) DB::table('listings')->where('id', $id)->first(['latitude', 'longitude']))
        ->toEqual(['latitude' => 44.93, 'longitude' => 4.89]);
});

test('listings:geocode s\'arrête au premier refus réseau, sans géocoder l\'annonce suivante', function (): void {
    annonceAGeocoder('Valence', '26');
    annonceAGeocoder('Lyon', '69');
    $communes = [];
    MockClient::global([GeocoderCommune::class => function (PendingRequest $envoi) use (&$communes): MockResponse {
        $communes[] = (string) $envoi->query()->get('q');

        return MockResponse::make()->throw(
            fn (PendingRequest $attente): FatalRequestException => new FatalRequestException(new RuntimeException('Connection refused'), $attente)
        );
    }]);

    expect(fn () => $this->artisan('listings:geocode')->run())
        ->toThrow(fn (EchecAppelExterne $echec) => expect($echec->motif)->toBe('réseau'));

    expect(array_unique($communes))->toHaveCount(1);
});

test('une commune que la BAN refuserait ne s\'envoie pas', function (): void {
    annonceAGeocoder('Y', '89');
    $client = MockClient::global([GeocoderCommune::class => MockResponse::make(['features' => []])]);

    $this->artisan('listings:geocode')->assertSuccessful();

    $client->assertNothingSent();
});
