<?php

use App\Domaines\Commun\AppelsExternes\Bodacc\LireAnnoncesDuJour;
use App\Models\Company;
use App\Models\DepotComptes;
use App\Models\TacheAvancement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

/**
 * Lecture des dépôts des comptes du BODACC, jour par jour (ADR-015).
 */
uses(RefreshDatabase::class);

const LECTURE_DEPOTS = 'comptes:lire-depots-bodacc';
const SIREN_DEPOT = '552100554';
const SIREN_DEPOT_AUTRE = '732829320';

beforeEach(function (): void {
    Date::setTestNow('2026-11-29 10:00:00');
    Sleep::fake(syncWithCarbon: true);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * @param  array<string, mixed>  $remplace
 * @return array<string, mixed> les champs d'une annonce de dépôt, comme l'API les rend
 */
function annonceDeDepot(string $id, array $remplace = []): array
{
    return $remplace + [
        'id' => $id,
        'familleavis' => 'dpc',
        'registre' => SIREN_DEPOT.','.substr(SIREN_DEPOT, 0, 3).' '.substr(SIREN_DEPOT, 3, 3).' '.substr(SIREN_DEPOT, 6),
        'dateparution' => '2026-11-27',
        'depot' => json_encode(['dateCloture' => '2025-12-31', 'typeDepot' => 'Comptes annuels et rapports', 'descriptif' => ''], JSON_UNESCAPED_UNICODE),
    ];
}

/**
 * Chaque jour répond la liste de `$parJour` à son nom, sinon aucune annonce ; les jours demandés
 * se retrouvent dans l'objet rendu.
 *
 * @param  array<string, list<array<string, mixed>>>  $parJour  annonces par jour de parution
 * @return ArrayObject<int, array<string, mixed>> les paramètres de chaque requête reçue
 */
function joursDeDepots(array $parJour, int $statut = 200): ArrayObject
{
    $requetes = new ArrayObject;

    // Un second `global()` garde les réponses du premier : chaque simulation part d'un client neuf.
    MockClient::destroyGlobal();
    MockClient::global([
        LireAnnoncesDuJour::class => function (PendingRequest $attente) use ($parJour, $requetes, $statut): MockResponse {
            $parametres = $attente->query()->all();
            $requetes->append($parametres);

            if ($statut !== 200) {
                return MockResponse::make(['error' => 'panne'], $statut);
            }

            $jour = substr((string) $parametres['q'], strlen('dateparution >= '), 10);
            $annonces = $parJour[$jour] ?? [];

            return MockResponse::make([
                'nhits' => count($annonces),
                'records' => array_map(fn (array $champs): array => ['recordid' => 'r-'.$champs['id'], 'fields' => $champs], array_slice($annonces, $parametres['start'], $parametres['rows'])),
            ]);
        },
    ]);

    return $requetes;
}

function lireLesDepots(): int
{
    return Artisan::call(LECTURE_DEPOTS);
}

test('une annonce de dépôt s\'écrit sous son numéro, avec sa clôture, son type, sa confidentialité et sa parution', function (): void {
    TacheAvancement::query()->create(['tache' => LECTURE_DEPOTS, 'position' => '2026-11-26']);
    $entreprise = Company::factory()->create(['siren' => SIREN_DEPOT]);
    joursDeDepots(['2026-11-27' => [annonceDeDepot('C202600001', [
        'depot' => json_encode(['dateCloture' => '2025-12-31', 'typeDepot' => 'Comptes annuels et rapports', 'descriptif' => 'Cette société a également déposé une déclaration de confidentialité.']),
    ])]]);

    expect(lireLesDepots())->toBe(0);

    $depot = DepotComptes::query()->sole();

    expect($depot->annonce_id)->toBe('C202600001')
        ->and($depot->siren)->toBe(SIREN_DEPOT)
        ->and($depot->company_id)->toBe($entreprise->id)
        ->and($depot->date_cloture->toDateString())->toBe('2025-12-31')
        ->and($depot->type_depot)->toBe('Comptes annuels et rapports')
        ->and($depot->confidentialite)->toBe('Cette société a également déposé une déclaration de confidentialité.')
        ->and($depot->date_parution->toDateString())->toBe('2026-11-27')
        ->and(Artisan::all()[LECTURE_DEPOTS]->bilan()->traites)->toBe(1);
});

test('la famille dpc est demandée, un jour à la fois', function (): void {
    $requetes = joursDeDepots([]);

    lireLesDepots();

    expect($requetes[0])->toMatchArray([
        'dataset' => 'annonces-commerciales',
        'q' => 'dateparution >= 2022-01-01 AND dateparution <= 2022-01-01',
        'refine.familleavis' => 'dpc',
    ]);
});

test('un passage couvre 365 jours au plus et le suivant reprend au lendemain du dernier jour couvert', function (): void {
    $requetes = joursDeDepots([]);

    lireLesDepots();

    expect($requetes)->toHaveCount(365)
        ->and(TacheAvancement::query()->where('tache', LECTURE_DEPOTS)->value('position'))->toBe('2022-12-31');

    $requetes->exchangeArray([]);
    lireLesDepots();

    expect($requetes[0]['q'])->toBe('dateparution >= 2023-01-01 AND dateparution <= 2023-01-01');
});

test('les jours couverts vont jusqu\'à la veille', function (): void {
    TacheAvancement::query()->create(['tache' => LECTURE_DEPOTS, 'position' => '2026-11-26']);
    $requetes = joursDeDepots([]);

    lireLesDepots();

    expect($requetes)->toHaveCount(2)
        ->and(TacheAvancement::query()->where('tache', LECTURE_DEPOTS)->value('position'))->toBe('2026-11-28');
});

test('une annonce sans SIREN est comptée à part, sans échec ni écriture', function (): void {
    TacheAvancement::query()->create(['tache' => LECTURE_DEPOTS, 'position' => '2026-11-26']);
    joursDeDepots(['2026-11-27' => [annonceDeDepot('C202600002', ['registre' => null]), annonceDeDepot('C202600003')]]);

    expect(lireLesDepots())->toBe(0)
        ->and(Artisan::output())->toContain('annonces sans SIREN : 1')
        ->and(DepotComptes::query()->sole()->annonce_id)->toBe('C202600003');
});

test('un dépôt au SIREN mal formé n\'arrête pas la tâche', function (): void {
    TacheAvancement::query()->create(['tache' => LECTURE_DEPOTS, 'position' => '2026-11-26']);
    Log::spy();
    joursDeDepots(['2026-11-27' => [
        annonceDeDepot('C202600004', ['registre' => '123456789']),
        annonceDeDepot('C202600005'),
    ]]);

    expect(lireLesDepots())->toBe(0)
        ->and(Artisan::output())->toContain('annonces au SIREN mal formé : 1')
        ->and(DepotComptes::query()->sole()->annonce_id)->toBe('C202600005')
        ->and(TacheAvancement::query()->where('tache', LECTURE_DEPOTS)->value('position'))->toBe('2026-11-28');
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $contexte): bool => str_contains($message, 'SIREN mal formé') && $contexte['annonce'] === 'C202600004')->once();
});

test('une annonce sans numéro lisible est comptée à part', function (string $id): void {
    TacheAvancement::query()->create(['tache' => LECTURE_DEPOTS, 'position' => '2026-11-26']);
    joursDeDepots(['2026-11-27' => [annonceDeDepot($id), annonceDeDepot('C202600006')]]);

    expect(lireLesDepots())->toBe(0)
        ->and(Artisan::output())->toContain('annonces sans numéro lisible : 1')
        ->and(DepotComptes::query()->sole()->annonce_id)->toBe('C202600006');
})->with(['numéro vide' => [''], 'numéro de plus de vingt caractères' => [str_repeat('C', 21)]]);

test('l\'annonce relue met sa ligne à jour au lieu d\'en ajouter une', function (): void {
    joursDeDepots(['2022-01-01' => [annonceDeDepot('C202600007')]]);
    lireLesDepots();
    $entreprise = Company::factory()->create(['siren' => SIREN_DEPOT]);

    joursDeDepots(['2022-01-01' => [annonceDeDepot('C202600007', [
        'depot' => json_encode(['dateCloture' => '2024-06-30', 'typeDepot' => 'Comptes consolidés et rapports']),
    ])]]);
    Artisan::call(LECTURE_DEPOTS, ['--depuis-le-debut' => true]);

    $depot = DepotComptes::query()->sole();

    expect($depot->company_id)->toBe($entreprise->id)
        ->and($depot->date_cloture->toDateString())->toBe('2024-06-30')
        ->and($depot->type_depot)->toBe('Comptes consolidés et rapports');
});

test('un SIREN sans entreprise s\'écrit sans company_id, aucune entreprise n\'est créée', function (): void {
    TacheAvancement::query()->create(['tache' => LECTURE_DEPOTS, 'position' => '2026-11-26']);
    joursDeDepots(['2026-11-27' => [annonceDeDepot('C202600008', ['registre' => SIREN_DEPOT_AUTRE])]]);

    lireLesDepots();

    expect(DepotComptes::query()->sole()->company_id)->toBeNull()
        ->and(Company::withTrashed()->count())->toBe(0);
});

test('un dépôt sans objet lisible s\'écrit sans clôture, type ni confidentialité', function (mixed $depot): void {
    TacheAvancement::query()->create(['tache' => LECTURE_DEPOTS, 'position' => '2026-11-26']);
    joursDeDepots(['2026-11-27' => [annonceDeDepot('C202600009', ['depot' => $depot])]]);

    lireLesDepots();

    expect(DepotComptes::query()->sole())
        ->date_cloture->toBeNull()
        ->type_depot->toBeNull()
        ->confidentialite->toBeNull();
})->with(['absent' => [null], 'pas du JSON' => ['pas du json'], 'clôture en lettres' => ['{"dateCloture":"fin 2025"}']]);

test('une clôture au format jour/mois/année se lit comme une date ISO', function (): void {
    TacheAvancement::query()->create(['tache' => LECTURE_DEPOTS, 'position' => '2026-11-26']);
    joursDeDepots(['2026-11-27' => [annonceDeDepot('C202600010', ['depot' => '{"dateCloture":"31/12/2024"}'])]]);

    lireLesDepots();

    expect(DepotComptes::query()->sole()->date_cloture->toDateString())->toBe('2024-12-31');
});

test('un jour en échec n\'est pas couvert, la tâche échoue et le passage suivant le relit', function (): void {
    TacheAvancement::query()->create(['tache' => LECTURE_DEPOTS, 'position' => '2026-11-25']);
    joursDeDepots([], 503);

    expect(lireLesDepots())->toBe(1)
        ->and(TacheAvancement::query()->where('tache', LECTURE_DEPOTS)->value('position'))->toBe('2026-11-25');

    $requetes = joursDeDepots(['2026-11-26' => [annonceDeDepot('C202600011')]]);

    expect(lireLesDepots())->toBe(0)
        ->and($requetes[0]['q'])->toBe('dateparution >= 2026-11-26 AND dateparution <= 2026-11-26')
        ->and(DepotComptes::query()->count())->toBe(1);
});

test('la tâche déclare la chaîne dirigeants-comptes et aucune dépendance', function (): void {
    $tache = Artisan::all()[LECTURE_DEPOTS];

    expect($tache->chaine())->toBe('dirigeants-comptes')
        ->and($tache->apres())->toBe([]);
});
