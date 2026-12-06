<?php

use App\Domaines\Commun\AppelsExternes\Annuaire\ChercherEntreprises;
use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\Rattachement\SirenParLeNom;
use App\Models\SireneEntreprise;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-04 10:00:00');
    Sleep::fake(syncWithCarbon: true);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * @param  list<array<string, mixed>>  $resultats
 */
function annuaireDuNomRepond(array $resultats): MockClient
{
    MockClient::destroyGlobal();

    return MockClient::global([ChercherEntreprises::class => MockResponse::make(['results' => $resultats])]);
}

/**
 * @return array<string, mixed>
 */
function entrepriseDeLAnnuaire(string $siren, string $raisonSociale, ?string $sigle = null): array
{
    return ['siren' => $siren, 'nom_raison_sociale' => $raisonSociale, 'nom_complet' => $raisonSociale.($sigle === null ? '' : " ({$sigle})"), 'sigle' => $sigle];
}

function stockSirene(string $siren, string $raisonSociale, string $codePostal, string $departement, ?string $enseigne = null): void
{
    SireneEntreprise::query()->create([
        'siren' => $siren,
        'raison_sociale' => $raisonSociale,
        'enseigne' => $enseigne,
        'code_postal' => $codePostal,
        'departement' => $departement,
    ]);
}

function sirenParLeNom(): SirenParLeNom
{
    return app(SirenParLeNom::class);
}

test('un seul nom égal au stock du code postal rattache avec la confiance du stock, sans appel externe', function (): void {
    stockSirene('552100554', 'OLF MARCQ', '59700', '59');
    stockSirene('732829320', 'FLEURS DU NORD', '59700', '59');
    stockSirene('111222333', 'OLF MARCQ', '59000', '59');
    $client = annuaireDuNomRepond([]);

    expect(sirenParLeNom()->chercher('SARL Olf Marcq', '59700', '59'))
        ->toBe(['siren' => '552100554', 'methode' => 'stock_nom_code_postal', 'confiance' => 90]);
    $client->assertNothingSent();
});

test('l\'enseigne du stock rattache aussi', function (): void {
    stockSirene('552100554', 'SOCIETE DES BOULANGERIES REUNIES', '59700', '59', 'Pâtisserie Élysée');
    annuaireDuNomRepond([]);

    expect(sirenParLeNom()->chercher('pâtisserie-élysée', '59700', '59')['siren'] ?? null)->toBe('552100554');
});

test('deux candidats au stock : aucun rattachement, sans recours à la recherche', function (): void {
    stockSirene('552100554', 'BOULANGERIE', '59700', '59');
    stockSirene('732829320', 'MARTIN', '59700', '59', 'Boulangerie');
    $client = annuaireDuNomRepond([entrepriseDeLAnnuaire('111222333', 'BOULANGERIE')]);

    expect(sirenParLeNom()->chercher('Boulangerie', '59700', '59'))->toBeNull();
    $client->assertNothingSent();
});

test('sans candidat au stock, la recherche d\'entreprises rattache avec sa confiance, département passé', function (): void {
    stockSirene('732829320', 'FLEURS DU NORD', '59700', '59');
    $demandes = [];
    MockClient::global([ChercherEntreprises::class => function (PendingRequest $envoi) use (&$demandes): MockResponse {
        $demandes[] = $envoi->query()->all();

        return MockResponse::make(['results' => [
            entrepriseDeLAnnuaire('555666777', 'ACAMAS INTERNATIONAL', 'ACI'),
            entrepriseDeLAnnuaire('888999000', 'AUTRE SOCIETE'),
        ]]);
    }]);

    expect(sirenParLeNom()->chercher('Acamas International SAS', '59700', '59'))
        ->toBe(['siren' => '555666777', 'methode' => 'recherche_nom', 'confiance' => 70])
        ->and($demandes)->toHaveCount(1)
        ->and($demandes[0])->toMatchArray(['q' => 'Acamas International SAS', 'departement' => '59']);
});

test('sans code postal, la recherche est le seul recours, et sans département elle n\'en passe pas', function (): void {
    $demandes = [];
    MockClient::global([ChercherEntreprises::class => function (PendingRequest $envoi) use (&$demandes): MockResponse {
        $demandes[] = $envoi->query()->all();

        return MockResponse::make(['results' => [entrepriseDeLAnnuaire('555666777', 'ACAMAS')]]);
    }]);

    expect(sirenParLeNom()->chercher('Acamas', null, null)['methode'] ?? null)->toBe('recherche_nom')
        ->and($demandes[0])->not->toHaveKey('departement');
});

test('la Corse n\'est pas passée à la recherche, qui ne connaît que 2A et 2B', function (): void {
    $demandes = [];
    MockClient::global([ChercherEntreprises::class => function (PendingRequest $envoi) use (&$demandes): MockResponse {
        $demandes[] = $envoi->query()->all();

        return MockResponse::make(['results' => [entrepriseDeLAnnuaire('555666777', 'ACAMAS')]]);
    }]);

    sirenParLeNom()->chercher('Acamas', null, '20');

    expect($demandes[0])->not->toHaveKey('departement');
});

test('deux candidats parmi les résultats de la recherche : aucun rattachement', function (): void {
    annuaireDuNomRepond([entrepriseDeLAnnuaire('555666777', 'ACAMAS'), entrepriseDeLAnnuaire('888999000', 'SARL ACAMAS')]);

    expect(sirenParLeNom()->chercher('Acamas', null, '59'))->toBeNull();
});

test('un résultat de la recherche au nom différent, ou sans SIREN valable, ne rattache rien', function (): void {
    annuaireDuNomRepond([
        entrepriseDeLAnnuaire('555666777', 'ACAMAS DISTRIBUTION'),
        ['siren' => '12345', 'nom_raison_sociale' => 'ACAMAS'],
        ['nom_raison_sociale' => 'ACAMAS'],
    ]);

    expect(sirenParLeNom()->chercher('Acamas', null, '59'))->toBeNull();
});

test('un nom réduit à sa forme juridique ne cherche rien, ni au stock ni en ligne', function (): void {
    stockSirene('552100554', 'SARL', '59700', '59');
    $client = annuaireDuNomRepond([entrepriseDeLAnnuaire('555666777', 'SARL')]);

    expect(sirenParLeNom()->chercher('SARL', '59700', '59'))->toBeNull();
    $client->assertNothingSent();
});

test('une panne de la recherche lève l\'échec, à l\'appelant de s\'arrêter', function (int $statut): void {
    MockClient::global([ChercherEntreprises::class => MockResponse::make('panne', $statut)]);

    expect(fn () => sirenParLeNom()->chercher('Acamas', null, '59'))
        ->toThrow(function (EchecAppelExterne $echec): void {
            expect($echec->estUnePanne())->toBeTrue()->and($echec->service)->toBe('annuaire');
        });
})->with([503, 429]);

test('une réponse mal formée lève l\'échec, elle n\'est pas une demande refusée', function (): void {
    MockClient::global([ChercherEntreprises::class => MockResponse::make(['results' => 'rien'])]);

    expect(fn () => sirenParLeNom()->chercher('Acamas', null, '59'))->toThrow(EchecAppelExterne::class);
});

test('une demande refusée par la recherche (4xx) rend null', function (int $statut): void {
    $client = MockClient::global([ChercherEntreprises::class => MockResponse::make(['message' => 'refusée'], $statut)]);

    expect(sirenParLeNom()->chercher('Ac', null, '59'))->toBeNull();
    $client->assertSentCount(1);
})->with([400, 422]);
