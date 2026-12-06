<?php

use App\Domaines\Commun\AppelsExternes\Transentreprise\LireOffreTransentreprise;
use App\Domaines\Commun\Comparaison\Banc;
use App\Domaines\Commun\Comparaison\Rapport;
use App\Domaines\MisesEnVente\Comparaison\ComparaisonAnnonces;
use App\Models\Listing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

/**
 * Comparaison de l'état, du SIREN et du département de l'ancien code à ce que le contrôle écrirait
 * (ADR-011, ADR-017).
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    Date::setTestNow('2026-12-08 10:00:00');
    Sleep::fake(syncWithCarbon: true);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * @param  array<string, mixed>  $champs
 */
function annonceDeLAncienCode(string $id, array $champs = []): Listing
{
    return Listing::query()->create($champs + [
        'source' => 'transentreprise',
        'external_id' => $id,
        'url' => "https://www.transentreprise.com/offres/fiche/{$id}/hotel/hauts-de-france/nord",
        'departement' => '59',
        'is_active' => true,
        'scraped_at' => '2026-11-01 06:00:00',
    ]);
}

/**
 * @param  list<string>  $retirees  identifiants des offres retirées du site (404)
 */
function siteDeLaComparaisonRepond(array $retirees = []): void
{
    MockClient::destroyGlobal();
    MockClient::global([
        LireOffreTransentreprise::class => function (PendingRequest $envoi) use ($retirees): MockResponse {
            $id = explode('/', $envoi->getRequest()->resolveEndpoint())[3];

            return in_array($id, $retirees, true)
                ? MockResponse::make('absente', 404, ['Content-Type' => 'text/html'])
                : MockResponse::make('<html>offre</html>', 200, ['Content-Type' => 'text/html']);
        },
    ]);
}

function comparerLesAnnonces(int $echantillon = 10): Rapport
{
    return app(Banc::class)->comparer(app(ComparaisonAnnonces::class), $echantillon, 5);
}

test('l\'échantillon est pris parmi les annonces actives, borné par sa taille', function (): void {
    annonceDeLAncienCode('A');
    annonceDeLAncienCode('B');
    annonceDeLAncienCode('INACTIVE', ['is_active' => false]);

    expect(app(ComparaisonAnnonces::class)->cles(10))->toHaveCount(2)
        ->and(app(ComparaisonAnnonces::class)->cles(1))->toHaveCount(1);
});

test('les écarts attendus sont ceux des règles : source arrêtée, SIREN retiré, Corse, offre retirée', function (): void {
    annonceDeLAncienCode('IDEM');
    annonceDeLAncienCode('JAL', ['source' => 'jal', 'url' => 'https://www.annonces-legales.fr/consultation/x/1', 'siren' => '552100554']);
    annonceDeLAncienCode('SIREN', ['siren' => '732829320']);
    annonceDeLAncienCode('CORSE', ['url' => 'https://www.transentreprise.com/offres/fiche/CORSE/hotel/corse/corse-du-sud', 'departement' => '2a']);
    annonceDeLAncienCode('RETIREE');
    siteDeLaComparaisonRepond(['RETIREE']);

    $rapport = comparerLesAnnonces();
    $colonnes = $rapport->colonnes();

    expect($rapport->clesEnErreur())->toBe(0)
        ->and($colonnes['is_active']['differents'])->toBe(2)
        ->and($colonnes['siren']['differents'])->toBe(1)
        ->and($colonnes['departement']['differents'])->toBe(1)
        ->and(array_column($colonnes['departement']['exemples'], 2))->toBe(['20']);
});

test('la comparaison n\'écrit rien dans les annonces', function (): void {
    $annonce = annonceDeLAncienCode('SIREN', ['siren' => '732829320', 'departement' => '2a']);
    siteDeLaComparaisonRepond(['SIREN']);

    comparerLesAnnonces();

    expect($annonce->fresh()->only(['is_active', 'siren', 'departement', 'controle_le']))
        ->toBe(['is_active' => true, 'siren' => '732829320', 'departement' => '2a', 'controle_le' => null]);
});

test('domaines:comparer connaît le domaine des mises en vente', function (): void {
    annonceDeLAncienCode('IDEM');
    siteDeLaComparaisonRepond();

    expect(config('comparaison.domaines.mises-en-vente'))->toBe(ComparaisonAnnonces::class)
        ->and(Artisan::call('domaines:comparer', ['domaine' => 'mises-en-vente', '--echantillon' => 50]))->toBe(0);
});
