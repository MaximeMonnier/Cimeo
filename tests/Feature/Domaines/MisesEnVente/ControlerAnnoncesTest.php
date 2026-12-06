<?php

use App\Domaines\Commun\AppelsExternes\Transentreprise\LireOffreTransentreprise;
use App\Models\Listing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

/**
 * `annonces:controler` : rotation des annonces actives, sources arrêtées passées inactives, champs
 * réécrits selon les règles actuelles (ADR-017, R71, R73, #519).
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    Date::setTestNow('2026-12-08 09:00:00');
    Sleep::fake(syncWithCarbon: true);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * @param  array<string, mixed>  $champs
 */
function annonceAControler(string $id, array $champs = []): Listing
{
    return Listing::query()->create($champs + [
        'source' => 'transentreprise',
        'external_id' => $id,
        'url' => "https://www.transentreprise.com/offres/fiche/{$id}/hotel/corse/corse-du-sud",
        'is_active' => true,
        'scraped_at' => '2026-11-01 06:00:00',
    ]);
}

/**
 * Le site répond par chemin : un statut par identifiant d'offre (200 par défaut) ; les chemins lus
 * sont rendus dans `$lus`.
 *
 * @param  array<string, int>  $statuts
 * @param  list<string>  $lus
 */
function siteTransentrepriseRepond(array $statuts = [], array &$lus = []): void
{
    MockClient::destroyGlobal();
    MockClient::global([
        LireOffreTransentreprise::class => function (PendingRequest $envoi) use ($statuts, &$lus): MockResponse {
            $id = explode('/', $envoi->getRequest()->resolveEndpoint())[3];
            $lus[] = $id;
            $statut = $statuts[$id] ?? 200;

            return MockResponse::make($statut === 200 ? '<html>offre</html>' : 'absente', $statut, ['Content-Type' => 'text/html; charset=UTF-8']);
        },
    ]);
}

test('une offre en ligne garde son état, son SIREN de l\'ancien code est retiré et son département réécrit', function (): void {
    $annonce = annonceAControler('COR1', ['siren' => '123456789', 'siren_confidence' => 70, 'departement' => '2a']);
    siteTransentrepriseRepond();

    $this->artisan('annonces:controler')->assertSuccessful();

    $annonce->refresh();
    expect($annonce->is_active)->toBeTrue()
        ->and($annonce->siren)->toBeNull()
        ->and($annonce->siren_confidence)->toBeNull()
        ->and($annonce->departement)->toBe('20')
        ->and($annonce->controle_le?->toDateTimeString())->toBe('2026-12-08 09:00:00');
});

test('une offre retirée du site passe inactive', function (int $statut): void {
    $annonce = annonceAControler('HDF1');
    siteTransentrepriseRepond(['HDF1' => $statut]);

    $this->artisan('annonces:controler')->assertSuccessful();

    expect($annonce->refresh()->is_active)->toBeFalse();
})->with([404, 410]);

test('une annonce du JAL ou du Greffe passe inactive sans appel', function (string $source): void {
    $annonce = annonceAControler('ANCIENNE', ['source' => $source, 'url' => 'https://www.annonces-legales.fr/consultation/x/1']);
    $lus = [];
    siteTransentrepriseRepond([], $lus);

    $this->artisan('annonces:controler')->expectsOutputToContain('annonces de sources arrêtées, passées inactives : 1')->assertSuccessful();

    expect($annonce->refresh()->is_active)->toBeFalse()
        ->and($annonce->controle_le)->not->toBeNull()
        ->and($lus)->toBe([]);
})->with(['jal', 'greffe']);

test('deux passages à --limite=1 contrôlent les deux annonces, jamais contrôlée d\'abord puis la plus ancienne', function (): void {
    annonceAControler('A', ['controle_le' => '2026-12-01 09:00:00']);
    annonceAControler('B', ['controle_le' => '2026-11-20 09:00:00']);
    annonceAControler('C');
    $lus = [];
    siteTransentrepriseRepond([], $lus);

    $this->artisan('annonces:controler', ['--limite' => 1])->assertSuccessful();
    $this->artisan('annonces:controler', ['--limite' => 1])->assertSuccessful();
    $this->artisan('annonces:controler', ['--limite' => 1])->assertSuccessful();

    expect($lus)->toBe(['C', 'B', 'A']);
});

test('une panne du site arrête le passage et sort en erreur, sans dater les annonces suivantes', function (): void {
    $premiere = annonceAControler('A');
    $seconde = annonceAControler('B');
    $lus = [];
    siteTransentrepriseRepond(['A' => 503, 'B' => 503], $lus);

    $this->artisan('annonces:controler')->assertFailed();

    expect($lus)->toBe(['A', 'A', 'A'])
        ->and($premiere->refresh()->controle_le)->toBeNull()
        ->and($seconde->refresh()->controle_le)->toBeNull()
        ->and($premiere->is_active)->toBeTrue();
});

test('un refus propre à l\'offre est compté et daté, l\'offre suivante est contrôlée', function (): void {
    $refusee = annonceAControler('A');
    $suivante = annonceAControler('B');
    siteTransentrepriseRepond(['A' => 403]);

    $this->artisan('annonces:controler')->assertFailed();

    expect($refusee->refresh()->controle_le)->not->toBeNull()
        ->and($refusee->is_active)->toBeTrue()
        ->and($suivante->refresh()->controle_le)->not->toBeNull();
});

test('une adresse hors du site est un refus daté, sans appel', function (): void {
    $annonce = annonceAControler('AILLEURS', ['url' => 'https://ailleurs.test/offre']);
    $lus = [];
    siteTransentrepriseRepond([], $lus);

    $this->artisan('annonces:controler')->assertFailed();

    expect($annonce->refresh()->controle_le)->not->toBeNull()
        ->and($lus)->toBe([]);
});
