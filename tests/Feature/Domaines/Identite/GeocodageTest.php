<?php

use App\Domaines\Commun\AppelsExternes\Ban\Geocoder;
use App\Domaines\Commun\Taches\Bilan;
use App\Domaines\Identite\Ecriture\Geocodage;
use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

uses(RefreshDatabase::class);

const TACHE_GEOCODAGE = 'identite:geocoder-entreprises';

beforeEach(function (): void {
    Date::setTestNow('2026-11-21 10:00:00');
    Sleep::fake(syncWithCarbon: true);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * @return array<string, mixed>
 */
function reponseBan(float $score, float $longitude = 2.3319, float $latitude = 48.8689): array
{
    return [
        'type' => 'FeatureCollection',
        'features' => [[
            'type' => 'Feature',
            'geometry' => ['type' => 'Point', 'coordinates' => [$longitude, $latitude]],
            'properties' => ['score' => $score, 'label' => '1 Rue de la Paix 75002 Paris'],
        ]],
    ];
}

/**
 * La BAN rend un point de score 0.9 pour chaque adresse, sauf celles de `$reponses` (statut et corps).
 * Rend, dans l'ordre, la requête de chaque envoi, relances comprises.
 *
 * @param  array<string, array{int, array<string, mixed>}>  $reponses  par adresse (`q`)
 * @return ArrayObject<int, array<string, mixed>>
 */
function banRepond(array $reponses = []): ArrayObject
{
    $envois = new ArrayObject;

    MockClient::global([
        Geocoder::class => function (PendingRequest $attente) use ($reponses, $envois): MockResponse {
            $requete = $attente->query()->all();
            $envois[] = $requete;
            [$statut, $corps] = $reponses[$requete['q']] ?? [200, reponseBan(0.9)];

            return MockResponse::make($corps, $statut);
        },
    ]);

    return $envois;
}

/**
 * @param  ArrayObject<int, array<string, mixed>>  $envois
 * @return list<string> chaque adresse envoyée, une fois, relances comprises
 */
function adressesEnvoyees(ArrayObject $envois): array
{
    return array_values(array_unique(array_column($envois->getArrayCopy(), 'q')));
}

/**
 * @param  array<string, mixed>  $attributs
 */
function entrepriseSansPoint(array $attributs = []): Company
{
    return Company::factory()->create($attributs + [
        'address' => '1 RUE DE LA PAIX',
        'postal_code' => '75002',
        'code_commune' => '75102',
        'latitude' => null,
        'longitude' => null,
    ]);
}

function bilanGeocodage(): Bilan
{
    return Artisan::all()[TACHE_GEOCODAGE]->bilan();
}

test('une entreprise sans point reçoit celui de la BAN, de provenance `geocodage`, cherché par code commune', function (): void {
    $envois = banRepond();
    $entreprise = entrepriseSansPoint();

    expect(Artisan::call(TACHE_GEOCODAGE))->toBe(0);

    $entreprise->refresh();

    expect($envois->getArrayCopy())->toBe([['q' => '1 RUE DE LA PAIX', 'limit' => 1, 'citycode' => '75102']])
        ->and([$entreprise->latitude, $entreprise->longitude])->toBe([48.8689, 2.3319])
        ->and($entreprise->geocodage_source)->toBe('ban')
        ->and($entreprise->geocodage_maj_le->toDateTimeString())->toBe(Date::now()->toDateTimeString())
        ->and($entreprise->geocodage_echec_le)->toBeNull()
        ->and($entreprise->geocodage_adresse)->toBe(Geocodage::empreinte($entreprise))
        ->and(bilanGeocodage()->traites)->toBe(1);
});

test('sans code commune, le code postal borne la recherche', function (): void {
    $envois = banRepond();
    entrepriseSansPoint(['code_commune' => null]);

    Artisan::call(TACHE_GEOCODAGE);

    expect($envois->getArrayCopy())->toBe([['q' => '1 RUE DE LA PAIX', 'limit' => 1, 'postcode' => '75002']]);
});

test('un score sous 0.5 ou une réponse vide est un échec daté, point inchangé', function (array $corps): void {
    banRepond(['1 RUE DE LA PAIX' => [200, $corps]]);
    $entreprise = entrepriseSansPoint();

    expect(Artisan::call(TACHE_GEOCODAGE))->toBe(0);

    $entreprise->refresh();

    expect($entreprise->latitude)->toBeNull()
        ->and($entreprise->geocodage_source)->toBeNull()
        ->and($entreprise->geocodage_echec_le->toDateTimeString())->toBe(Date::now()->toDateTimeString())
        ->and($entreprise->geocodage_adresse)->toBe(Geocodage::empreinte($entreprise))
        ->and(bilanGeocodage()->traites)->toBe(1)
        ->and(bilanGeocodage()->echecs)->toBe(0);
})->with([
    'score 0.3' => [reponseBan(0.3)],
    'aucun résultat' => [['type' => 'FeatureCollection', 'features' => []]],
]);

test('une adresse que la BAN refuserait est un échec daté, sans appel', function (string $adresse): void {
    $envois = banRepond();
    $entreprise = entrepriseSansPoint(['address' => $adresse]);

    expect(Artisan::call(TACHE_GEOCODAGE))->toBe(0)
        ->and($envois->count())->toBe(0)
        ->and($entreprise->fresh()->geocodage_echec_le->toDateTimeString())->toBe(Date::now()->toDateTimeString())
        ->and(bilanGeocodage()->traites)->toBe(1);
})->with([
    'deux caractères' => ['  RN '],
    'plus de 200 caractères' => [str_repeat('A', 201)],
    'sans lettre ni chiffre en tête' => ['(1 RUE DE LA PAIX)'],
]);

test('sans code commune ni code postal bien formé, l\'adresse est un échec daté, sans appel', function (?string $codeCommune, string $codePostal): void {
    $envois = banRepond();
    $entreprise = entrepriseSansPoint(['code_commune' => $codeCommune, 'postal_code' => $codePostal]);

    expect(Artisan::call(TACHE_GEOCODAGE))->toBe(0)
        ->and($envois->count())->toBe(0)
        ->and($entreprise->fresh()->geocodage_echec_le->toDateTimeString())->toBe(Date::now()->toDateTimeString());
})->with([
    'code postal étranger' => [null, 'N1 7GU'],
    'code postal tronqué' => [null, '1060'],
    'code commune mal formé' => ['9X123', '99'],
]);

test('un code commune mal formé laisse chercher par code postal, la Corse est un code commune', function (string $codeCommune, array $attendu): void {
    $envois = banRepond();
    entrepriseSansPoint(['code_commune' => $codeCommune, 'postal_code' => '20000']);

    Artisan::call(TACHE_GEOCODAGE);

    expect(array_diff_key($envois[0], ['q' => true, 'limit' => true]))->toBe($attendu);
})->with([
    'mal formé' => ['2C004', ['postcode' => '20000']],
    'Corse' => ['2A004', ['citycode' => '2A004']],
]);

test('un échec de la BAN est journalisé avec le SIREN de l\'entreprise', function (): void {
    Log::spy();
    banRepond(['1 RUE DE LA PAIX' => [500, ['message' => 'panne']]]);
    $entreprise = entrepriseSansPoint();

    Artisan::call(TACHE_GEOCODAGE);

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $contexte): bool => $message === 'Tâche '.TACHE_GEOCODAGE.' : échec'
        && $contexte['siren'] === $entreprise->siren
        && $contexte['cle'] === $entreprise->id)->once();
});

test('une adresse est envoyée sans les blancs qui l\'entourent, accents et 200 caractères admis', function (): void {
    $envois = banRepond();
    $longue = 'É'.str_repeat('a', 199);
    entrepriseSansPoint(['address' => '  12 RUE DE L\'ÉGLISE ']);
    entrepriseSansPoint(['address' => $longue]);

    Artisan::call(TACHE_GEOCODAGE);

    expect(adressesEnvoyees($envois))->toBe(['12 RUE DE L\'ÉGLISE', $longue]);
});

test('un échec n\'est pas rejoué tant que l\'adresse ne change pas, même quand l\'identité est relue', function (): void {
    $envois = banRepond(['1 RUE DE LA PAIX' => [200, reponseBan(0.3)]]);
    $entreprise = entrepriseSansPoint();
    Artisan::call(TACHE_GEOCODAGE);

    Date::setTestNow(Date::now()->addDay());
    $entreprise->update(['identite_maj_le' => Date::now()]);

    expect(Artisan::call(TACHE_GEOCODAGE))->toBe(0)
        ->and(adressesEnvoyees($envois))->toBe(['1 RUE DE LA PAIX'])
        ->and(bilanGeocodage()->traites)->toBe(0);
});

test('un échec est rejoué quand l\'adresse change', function (): void {
    $envois = banRepond(['1 RUE DE LA PAIX' => [200, reponseBan(0.3)]]);
    $entreprise = entrepriseSansPoint();
    Artisan::call(TACHE_GEOCODAGE);

    $entreprise->update(['address' => '3 RUE DE LA PAIX', 'identite_maj_le' => Date::now()->addDay()]);

    expect(Artisan::call(TACHE_GEOCODAGE))->toBe(0)
        ->and(adressesEnvoyees($envois))->toBe(['1 RUE DE LA PAIX', '3 RUE DE LA PAIX'])
        ->and($entreprise->fresh()->latitude)->toBe(48.8689)
        ->and($entreprise->fresh()->geocodage_echec_le)->toBeNull();
});

test('un point dont l\'adresse a changé depuis son géocodage est regéocodé', function (): void {
    $envois = banRepond(['8 AVENUE FOCH' => [200, reponseBan(0.8, 2.29, 48.87)]]);
    $entreprise = entrepriseSansPoint();
    Artisan::call(TACHE_GEOCODAGE);

    Date::setTestNow(Date::now()->addMonth());
    $entreprise->update(['address' => '8 AVENUE FOCH', 'code_commune' => '75116', 'postal_code' => '75116', 'identite_maj_le' => Date::now()]);

    expect(Artisan::call(TACHE_GEOCODAGE))->toBe(0);

    $entreprise->refresh();

    expect(adressesEnvoyees($envois))->toBe(['1 RUE DE LA PAIX', '8 AVENUE FOCH'])
        ->and([$entreprise->latitude, $entreprise->longitude])->toBe([48.87, 2.29])
        ->and($entreprise->geocodage_maj_le->toDateTimeString())->toBe(Date::now()->toDateTimeString());
});

test('un point de l\'ancien géocodage, sans empreinte, est gardé et reçoit son empreinte, sans appel', function (): void {
    $envois = banRepond();
    $entreprise = entrepriseSansPoint(['latitude' => 45.75, 'longitude' => 4.85, 'identite_maj_le' => Date::now()]);

    expect(Artisan::call(TACHE_GEOCODAGE))->toBe(0);

    $entreprise->refresh();

    expect($envois->count())->toBe(0)
        ->and([$entreprise->latitude, $entreprise->longitude])->toBe([45.75, 4.85])
        ->and($entreprise->geocodage_adresse)->toBe(Geocodage::empreinte($entreprise))
        ->and($entreprise->geocodage_source)->toBeNull()
        ->and(bilanGeocodage()->traites)->toBe(1);

    expect(Artisan::call(TACHE_GEOCODAGE))->toBe(0)
        ->and($envois->count())->toBe(0)
        ->and(bilanGeocodage()->traites)->toBe(0);
});

test('un code postal vide garde la même empreinte d\'un passage à l\'autre', function (?string $codePostal): void {
    $envois = banRepond(['1 RUE DE LA PAIX' => [200, reponseBan(0.3)]]);
    entrepriseSansPoint(['postal_code' => $codePostal]);

    Artisan::call(TACHE_GEOCODAGE);
    Artisan::call(TACHE_GEOCODAGE);

    expect($envois->count())->toBe(1);
})->with(['nul' => null, 'chaîne vide' => '']);

test('une entreprise sans adresse, ou sans code commune ni code postal, est ignorée', function (array $attributs): void {
    $envois = banRepond();
    $entreprise = entrepriseSansPoint($attributs);

    expect(Artisan::call(TACHE_GEOCODAGE))->toBe(0)
        ->and($envois->count())->toBe(0)
        ->and($entreprise->fresh()->geocodage_adresse)->toBeNull()
        ->and(bilanGeocodage()->traites)->toBe(0);
})->with([
    'adresse nulle' => [['address' => null]],
    'adresse vide' => [['address' => '']],
    'sans code' => [['code_commune' => null, 'postal_code' => '']],
]);

test('une entreprise retirée est ignorée', function (): void {
    $envois = banRepond();
    entrepriseSansPoint()->delete();

    expect(Artisan::call(TACHE_GEOCODAGE))->toBe(0)
        ->and($envois->count())->toBe(0);
});

test('un refus de la BAN est compté, n\'écrit rien et laisse géocoder l\'entreprise suivante', function (int $statut, array $corps): void {
    $envois = banRepond(['1 RUE DE LA PAIX' => [$statut, $corps]]);
    $enPanne = entrepriseSansPoint();
    $suivante = entrepriseSansPoint(['address' => '2 RUE DE LA PAIX']);

    expect(Artisan::call(TACHE_GEOCODAGE))->toBe(1)
        ->and(adressesEnvoyees($envois))->toBe(['1 RUE DE LA PAIX', '2 RUE DE LA PAIX'])
        ->and($enPanne->fresh()->only(['latitude', 'geocodage_adresse', 'geocodage_echec_le', 'geocodage_source']))
        ->toBe(['latitude' => null, 'geocodage_adresse' => null, 'geocodage_echec_le' => null, 'geocodage_source' => null])
        ->and($suivante->fresh()->latitude)->toBe(48.8689)
        ->and(bilanGeocodage()->echecs)->toBe(1)
        ->and(bilanGeocodage()->traites)->toBe(1);
})->with([
    'erreur 500' => [500, ['message' => 'panne']],
    'requête refusée' => [400, ['code' => 400, 'message' => 'q must contain between 3 and 200 chars']],
    'premier résultat sans score' => [200, ['features' => [['geometry' => ['coordinates' => [2.3, 48.8]], 'properties' => []]]]],
    'premier résultat sans coordonnées' => [200, ['features' => [['geometry' => [], 'properties' => ['score' => 0.9]]]]],
    'résultats mal formés' => [200, ['features' => 'aucun']],
]);

test('trois échecs de suite arrêtent la tâche, et le passage suivant reprend au premier d\'entre eux', function (): void {
    $adresses = ['1 RUE A', '2 RUE B', '3 RUE C', '4 RUE D'];
    $envois = banRepond(array_fill_keys($adresses, [500, ['message' => 'panne']]));

    foreach ($adresses as $adresse) {
        entrepriseSansPoint(['address' => $adresse]);
    }

    expect(Artisan::call(TACHE_GEOCODAGE))->toBe(1)
        ->and(adressesEnvoyees($envois))->toBe(array_slice($adresses, 0, 3))
        ->and(bilanGeocodage()->echecs)->toBe(3)
        ->and(Company::query()->whereNotNull('geocodage_adresse')->count())->toBe(0);

    MockClient::destroyGlobal();
    $relues = banRepond();

    expect(Artisan::call(TACHE_GEOCODAGE))->toBe(0)
        ->and(adressesEnvoyees($relues))->toBe($adresses);
});

test('un passage lit au plus `--limite` entreprises, et le suivant reprend où il s\'est arrêté', function (): void {
    $envois = banRepond();

    foreach (['1 RUE A', '2 RUE B', '3 RUE C'] as $adresse) {
        entrepriseSansPoint(['address' => $adresse]);
    }

    expect(Artisan::call(TACHE_GEOCODAGE, ['--limite' => 2]))->toBe(0)
        ->and(adressesEnvoyees($envois))->toBe(['1 RUE A', '2 RUE B']);

    expect(Artisan::call(TACHE_GEOCODAGE, ['--limite' => 2]))->toBe(0)
        ->and(adressesEnvoyees($envois))->toBe(['1 RUE A', '2 RUE B', '3 RUE C']);
});

test('les entreprises déjà essayées sont lues au-delà d\'un lot de 1000 sans compter dans la limite', function (): void {
    $envois = banRepond();
    $dejaEssayee = entrepriseSansPoint(['address' => '5 RUE DEJA ESSAYEE']);
    Geocodage::echec($dejaEssayee, Geocodage::empreinte($dejaEssayee), Date::now()->subDay());
    Company::factory()->count(1000)->create($dejaEssayee->only(['address', 'postal_code', 'code_commune', 'latitude', 'longitude', 'geocodage_echec_le', 'geocodage_adresse']));
    entrepriseSansPoint(['address' => '1 RUE A']);
    entrepriseSansPoint(['address' => '2 RUE B']);

    expect(Artisan::call(TACHE_GEOCODAGE, ['--limite' => 1]))->toBe(0)
        ->and(adressesEnvoyees($envois))->toBe(['1 RUE A']);

    expect(Artisan::call(TACHE_GEOCODAGE, ['--limite' => 1]))->toBe(0)
        ->and(adressesEnvoyees($envois))->toBe(['1 RUE A', '2 RUE B']);
});

test('un échec compte dans la limite', function (): void {
    $envois = banRepond(['1 RUE A' => [500, ['message' => 'panne']]]);
    entrepriseSansPoint(['address' => '1 RUE A']);
    entrepriseSansPoint(['address' => '2 RUE B']);

    expect(Artisan::call(TACHE_GEOCODAGE, ['--limite' => 1]))->toBe(1)
        ->and(adressesEnvoyees($envois))->toBe(['1 RUE A']);

    expect(Artisan::call(TACHE_GEOCODAGE, ['--limite' => 1]))->toBe(0)
        ->and(adressesEnvoyees($envois))->toBe(['1 RUE A', '2 RUE B']);
});

test('une limite qui n\'est pas un entier positif est un échec, sans appel', function (string $limite): void {
    $envois = banRepond();
    entrepriseSansPoint();

    expect(Artisan::call(TACHE_GEOCODAGE, ['--limite' => $limite]))->toBe(1)
        ->and($envois->count())->toBe(0);
})->with(['zéro' => '0', 'texte' => 'tout']);

test('la tâche est de la chaîne `identite`, sans dépendance', function (): void {
    $tache = Artisan::all()[TACHE_GEOCODAGE];

    expect($tache->chaine())->toBe('identite')
        ->and($tache->apres())->toBe([]);
});
