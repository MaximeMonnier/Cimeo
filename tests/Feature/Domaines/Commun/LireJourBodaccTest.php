<?php

use App\Domaines\Commun\AppelsExternes\Bodacc\LectureBodaccIncomplete;
use App\Domaines\Commun\AppelsExternes\Bodacc\LireAnnoncesDuJour;
use App\Domaines\Commun\AppelsExternes\Bodacc\LireJourBodacc;
use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Sleep::fake(syncWithCarbon: true);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * Le BODACC répond à `$reponse` pour chaque requête de lecture ; rend les paramètres reçus.
 *
 * @param  Closure(array<string, mixed>): MockResponse  $reponse
 * @return ArrayObject<int, array<string, mixed>>
 */
function jourBodaccSimule(Closure $reponse): ArrayObject
{
    $requetes = new ArrayObject;

    MockClient::global([
        LireAnnoncesDuJour::class => function (PendingRequest $attente) use ($reponse, $requetes): MockResponse {
            $parametres = $attente->query()->all();
            $requetes->append($parametres);

            return $reponse($parametres);
        },
    ]);

    return $requetes;
}

/**
 * Des enregistrements au format de l'API, `$prefixe` distinguant ceux d'un lot de ceux d'un autre.
 *
 * @return list<array{recordid: string, fields: array<string, string>}>
 */
function enregistrementsBodacc(int $nombre, string $prefixe): array
{
    return array_map(
        fn (int $rang): array => ['recordid' => "{$prefixe}-{$rang}", 'fields' => ['id' => "{$prefixe}{$rang}"]],
        range(1, $nombre),
    );
}

/**
 * @param  list<array<string, mixed>>  $enregistrements
 * @param  array<string, mixed>  $parametres
 */
function pageBodaccDemandee(array $enregistrements, array $parametres): MockResponse
{
    return MockResponse::make([
        'nhits' => count($enregistrements),
        'records' => array_slice($enregistrements, $parametres['start'], $parametres['rows']),
    ]);
}

/**
 * @return list<array<string, mixed>>
 */
function lireUnJourBodacc(): array
{
    return LireJourBodacc::annonces(app(Porte::class), '2026-11-07', 'dpc');
}

test('un jour est lu page par page, pour son jour et sa famille, une fois chaque annonce', function (): void {
    $enregistrements = enregistrementsBodacc(250, 'dpc');
    $requetes = jourBodaccSimule(fn (array $parametres): MockResponse => pageBodaccDemandee($enregistrements, $parametres));

    $annonces = lireUnJourBodacc();

    expect(array_column($requetes->getArrayCopy(), 'start'))->toBe([0, 100, 200])
        ->and($requetes[0])->toMatchArray([
            'dataset' => 'annonces-commerciales',
            'q' => 'dateparution >= 2026-11-07 AND dateparution <= 2026-11-07',
            'refine.familleavis' => 'dpc',
            'rows' => 100,
            'sort' => 'numeroannonce',
        ])
        ->and($annonces)->toHaveCount(250)
        ->and(array_column($annonces, 'id'))->toBe(array_column(array_column($enregistrements, 'fields'), 'id'));
});

test('un jour sans annonce rend une liste vide, en une requête', function (): void {
    $requetes = jourBodaccSimule(fn (): MockResponse => MockResponse::make(['nhits' => 0, 'records' => []]));

    expect(lireUnJourBodacc())->toBe([])
        ->and($requetes)->toHaveCount(1);
});

test('un jour au-dessus de 10000 annonces est relu par département', function (): void {
    $parDepartement = [
        '75' => enregistrementsBodacc(5001, 'paris'),
        '2A' => enregistrementsBodacc(5000, 'corse'),
    ];
    $requetes = jourBodaccSimule(function (array $parametres) use ($parDepartement): MockResponse {
        if (isset($parametres['refine.numerodepartement'])) {
            return pageBodaccDemandee($parDepartement[$parametres['refine.numerodepartement']], $parametres);
        }

        if (($parametres['facet'] ?? null) === 'numerodepartement') {
            return MockResponse::make(['nhits' => 10001, 'records' => [], 'facet_groups' => [
                ['name' => 'familleavis', 'facets' => [['name' => 'dpc', 'count' => 10001]]],
                ['name' => 'numerodepartement', 'facets' => [['name' => '75', 'count' => 5001], ['name' => '2A', 'count' => 5000]]],
            ]]);
        }

        return MockResponse::make(['nhits' => 10001, 'records' => enregistrementsBodacc(100, 'tout')]);
    });

    expect(lireUnJourBodacc())->toHaveCount(10001)
        ->and($requetes[1])->toMatchArray(['rows' => 0, 'facet' => 'numerodepartement'])
        ->and(array_values(array_unique(array_filter(array_column($requetes->getArrayCopy(), 'refine.numerodepartement')))))->toBe(['75', '2A']);
});

test('un département au-dessus de 10000 annonces est une lecture incomplète', function (): void {
    jourBodaccSimule(function (array $parametres): MockResponse {
        if (($parametres['facet'] ?? null) === 'numerodepartement') {
            return MockResponse::make(['nhits' => 20000, 'records' => [], 'facet_groups' => [
                ['name' => 'numerodepartement', 'facets' => [['name' => '75', 'count' => 10001]]],
            ]]);
        }

        return MockResponse::make(['nhits' => isset($parametres['refine.numerodepartement']) ? 10001 : 20000, 'records' => []]);
    });

    expect(lireUnJourBodacc(...))->toThrow(LectureBodaccIncomplete::class, 'jour 2026-11-07 famille dpc département 75 au-dessus de 10000');
});

test('un compte lu différent de celui annoncé est une lecture incomplète', function (): void {
    $premierePage = enregistrementsBodacc(100, 'dpc');
    jourBodaccSimule(fn (array $parametres): MockResponse => MockResponse::make([
        'nhits' => 150,
        'records' => $parametres['start'] === 0 ? $premierePage : array_slice($premierePage, 0, 50),
    ]));

    expect(lireUnJourBodacc(...))->toThrow(LectureBodaccIncomplete::class, 'jour 2026-11-07 famille dpc : 100 annonces distinctes lues pour 150');
});

test('un enregistrement sans identifiant ou sans champs n\'est pas retenu, et la lecture est incomplète', function (): void {
    jourBodaccSimule(fn (): MockResponse => MockResponse::make(['nhits' => 3, 'records' => [
        ['recordid' => 'a', 'fields' => ['id' => 'a']],
        ['fields' => ['id' => 'sans-identifiant']],
        ['recordid' => 'c'],
    ]]));

    expect(lireUnJourBodacc(...))->toThrow(LectureBodaccIncomplete::class, '1 annonces distinctes lues pour 3');
});

test('un refus du BODACC lève EchecAppelExterne, jamais une liste vide', function (int $statut): void {
    jourBodaccSimule(fn (): MockResponse => MockResponse::make(['erreur' => 'refus'], $statut));

    expect(lireUnJourBodacc(...))->toThrow(EchecAppelExterne::class);
})->with(['panne' => 500, 'introuvable' => 404]);
