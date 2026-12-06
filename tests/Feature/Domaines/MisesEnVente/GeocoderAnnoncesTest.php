<?php

use App\Domaines\Commun\AppelsExternes\Ban\GeocoderCommune;
use App\Models\Listing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

/**
 * `annonces:geocoder` : le point d'une annonce est celui d'une commune de son département, jamais un
 * point hors du département (ADR-017, R72).
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    Date::setTestNow('2026-12-08 08:30:00');
    Sleep::fake(syncWithCarbon: true);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * @param  array<string, mixed>  $champs
 */
function annonceAPlacer(string $commune, ?string $departement, array $champs = []): Listing
{
    return Listing::query()->create($champs + [
        'source' => 'transentreprise',
        'external_id' => "offre-{$commune}-{$departement}",
        'url' => 'https://www.transentreprise.com/offres/fiche/X/y',
        'commune' => $commune,
        'departement' => $departement,
        'is_active' => true,
        'scraped_at' => '2026-11-01 06:00:00',
    ]);
}

/** @return array<string, mixed> */
function communeDeLaBan(string $citycode, float $lng, float $lat): array
{
    return ['geometry' => ['coordinates' => [$lng, $lat]], 'properties' => ['citycode' => $citycode, 'postcode' => $citycode]];
}

/**
 * @param  list<array<string, mixed>>|int  $communes  les communes rendues, ou le statut d'une panne
 * @param  list<string>  $cherchees
 */
function banDesAnnoncesRepond(array|int $communes, array &$cherchees = []): void
{
    MockClient::destroyGlobal();
    MockClient::global([GeocoderCommune::class => function (PendingRequest $envoi) use ($communes, &$cherchees): MockResponse {
        $cherchees[] = (string) $envoi->query()->get('q');

        return is_int($communes) ? MockResponse::make('panne', $communes) : MockResponse::make(['features' => $communes]);
    }]);
}

test('le point retenu est celui de la commune du département de l\'annonce', function (): void {
    $annonce = annonceAPlacer('Valence', '26');
    banDesAnnoncesRepond([communeDeLaBan('46300', -0.37, 39.47), communeDeLaBan('26362', 4.89, 44.93)]);

    $this->artisan('annonces:geocoder')->assertSuccessful();

    $annonce->refresh();
    expect([$annonce->latitude, $annonce->longitude])->toBe([44.93, 4.89])
        ->and($annonce->geocoded_at?->toDateTimeString())->toBe('2026-12-08 08:30:00');
});

test('un point hors du département est rejeté : le point de l\'ancien code est effacé', function (): void {
    $annonce = annonceAPlacer('Valence', '26', ['latitude' => 39.47, 'longitude' => -0.37, 'geocoded_at' => '2026-06-01 00:00:00']);
    banDesAnnoncesRepond([communeDeLaBan('46300', -0.37, 39.47)]);

    $this->artisan('annonces:geocoder')->expectsOutputToContain('annonces sans point dans leur département, point vide : 1')->assertSuccessful();

    $annonce->refresh();
    expect($annonce->latitude)->toBeNull()
        ->and($annonce->longitude)->toBeNull()
        ->and($annonce->geocoded_at?->toDateTimeString())->toBe('2026-12-08 08:30:00');
});

test('une annonce corse se place sur une commune en 2A ou 2B', function (): void {
    $annonce = annonceAPlacer('Ajaccio', '20');
    banDesAnnoncesRepond([communeDeLaBan('2A004', 8.73, 41.93)]);

    $this->artisan('annonces:geocoder')->assertSuccessful();

    expect($annonce->refresh()->latitude)->toBe(41.93);
});

test('une annonce sans département n\'appelle pas la BAN et reste sans point', function (): void {
    $annonce = annonceAPlacer('Valence', null);
    $cherchees = [];
    banDesAnnoncesRepond([communeDeLaBan('26362', 4.89, 44.93)], $cherchees);

    $this->artisan('annonces:geocoder')->assertSuccessful();

    expect($cherchees)->toBe([])
        ->and($annonce->refresh()->latitude)->toBeNull()
        ->and($annonce->geocoded_at)->not->toBeNull();
});

test('un essai récent n\'est pas refait, un essai de plus de trente jours l\'est', function (): void {
    annonceAPlacer('Valence', '26', ['geocoded_at' => '2026-12-01 00:00:00']);
    annonceAPlacer('Lyon', '69', ['geocoded_at' => '2026-10-01 00:00:00']);
    $cherchees = [];
    banDesAnnoncesRepond([], $cherchees);

    $this->artisan('annonces:geocoder')->assertSuccessful();

    expect($cherchees)->toBe(['Lyon']);
});

test('une panne de la BAN arrête le passage et sort en erreur', function (): void {
    $premiere = annonceAPlacer('Valence', '26');
    annonceAPlacer('Lyon', '69');
    $cherchees = [];
    banDesAnnoncesRepond(503, $cherchees);

    $this->artisan('annonces:geocoder')->assertFailed();

    expect(array_unique($cherchees))->toBe(['Valence'])
        ->and($premiere->refresh()->geocoded_at)->toBeNull();
});

test('un refus de la BAN propre à l\'annonce est daté, la suivante est placée', function (): void {
    $refusee = annonceAPlacer('Valence', '26');
    $suivante = annonceAPlacer('Lyon', '69');
    MockClient::global([GeocoderCommune::class => fn (PendingRequest $envoi): MockResponse => $envoi->query()->get('q') === 'Valence'
        ? MockResponse::make(['message' => 'refus'], 400)
        : MockResponse::make(['features' => [communeDeLaBan('69123', 4.83, 45.76)]])]);

    $this->artisan('annonces:geocoder')->assertFailed();

    expect($refusee->refresh()->geocoded_at)->not->toBeNull()
        ->and($refusee->latitude)->toBeNull()
        ->and($suivante->refresh()->latitude)->toBe(45.76);
});
