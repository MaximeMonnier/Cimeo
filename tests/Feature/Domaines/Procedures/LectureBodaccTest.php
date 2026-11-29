<?php

use App\Domaines\Commun\AppelsExternes\Bodacc\LireAnnoncesDuJour;
use App\Domaines\Commun\Taches\Bilan;
use App\Models\BodaccAnnouncement;
use App\Models\Company;
use App\Models\RattachementEnAttente;
use App\Models\TacheAvancement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Tests\Support\BodaccPayload;

uses(RefreshDatabase::class);

const LECTURE_BODACC = 'procedures:lire-annonces-bodacc';
const SIREN_PROCEDURE = '552100554';
const SIREN_PROCEDURE_AUTRE = '732829320';

beforeEach(function (): void {
    Date::setTestNow('2026-11-08 10:00:00');
    Sleep::fake(syncWithCarbon: true);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * Seule la famille `collective` répond et se compte : les autres sont vides (`AnnoncesRegistreTest`).
 *
 * @param  Closure(array<string, mixed>): MockResponse  $reponse
 * @return ArrayObject<int, array<string, mixed>> les paramètres de chaque requête reçue
 */
function bodaccSimule(Closure $reponse): ArrayObject
{
    $requetes = new ArrayObject;

    MockClient::global([
        LireAnnoncesDuJour::class => function (PendingRequest $attente) use ($reponse, $requetes): MockResponse {
            $parametres = $attente->query()->all();

            if ($parametres['refine.familleavis'] !== 'collective') {
                return pageBodacc(0);
            }

            $requetes->append($parametres);

            return $reponse($parametres);
        },
    ]);

    return $requetes;
}

/**
 * @param  list<array<string, mixed>>  $enregistrements
 */
function pageBodacc(int $total, array $enregistrements = []): MockResponse
{
    return MockResponse::make(['nhits' => $total, 'records' => $enregistrements]);
}

/**
 * @param  array<int, array<string, mixed>>  $enregistrements
 * @param  array<string, mixed>  $parametres
 */
function pageDemandee(array $enregistrements, array $parametres): MockResponse
{
    return pageBodacc(count($enregistrements), array_slice($enregistrements, $parametres['start'], $parametres['rows']));
}

/**
 * @param  array<string, mixed>  $champs
 * @return array<string, mixed>
 */
function annonceBodacc(int $rang, array $champs = []): array
{
    return BodaccPayload::procedure($champs + [
        'id' => "A2025{$rang}",
        'numeroannonce' => $rang,
        'jugement' => json_encode(['nature' => "Jugement {$rang}", 'date' => '2025-01-06'], JSON_UNESCAPED_UNICODE),
    ]);
}

/**
 * Enregistrements sans registre : comptés par la lecture, sans écriture.
 *
 * @return list<array<string, mixed>>
 */
function annoncesSansRegistre(int $nombre, string $prefixe): array
{
    $enregistrements = [];

    for ($rang = 0; $rang < $nombre; $rang++) {
        $enregistrements[] = ['recordid' => "{$prefixe}-{$rang}", 'fields' => ['id' => "{$prefixe}{$rang}"]];
    }

    return $enregistrements;
}

/**
 * @param  array<string, mixed>  $parametres
 */
function jourDemande(array $parametres): string
{
    preg_match('/\d{4}-\d{2}-\d{2}/', $parametres['q'], $trouve);

    return $trouve[0];
}

/**
 * @param  ArrayObject<int, array<string, mixed>>  $requetes
 * @return list<string> chaque jour demandé, une fois
 */
function joursDemandes(ArrayObject $requetes): array
{
    return array_values(array_unique(array_map(jourDemande(...), $requetes->getArrayCopy())));
}

function poserDernierJourCouvert(string $jour): void
{
    TacheAvancement::query()->create(['tache' => LECTURE_BODACC, 'position' => $jour]);
}

function dernierJourCouvert(): ?string
{
    return TacheAvancement::query()->where('tache', LECTURE_BODACC)->value('position');
}

function bilanLecture(): Bilan
{
    return Artisan::all()[LECTURE_BODACC]->bilan();
}

test('un jour est lu sur toutes ses pages', function (): void {
    poserDernierJourCouvert('2026-11-06');
    $annonces = array_map(annonceBodacc(...), range(1, 250));
    $annonces[248] = annonceBodacc(249, ['tribunal' => str_repeat('é', 300)]);
    $annonces[249] = annonceBodacc(250, ['jugement' => json_encode(['nature' => 'Jugement 250', 'date' => '1er juin 2016'])]);
    $requetes = bodaccSimule(fn (array $parametres): MockResponse => pageDemandee($annonces, $parametres));

    expect(Artisan::call(LECTURE_BODACC))->toBe(0)
        ->and(array_column($requetes->getArrayCopy(), 'start'))->toBe([0, 100, 200])
        ->and(BodaccAnnouncement::query()->count())->toBe(250)
        ->and(dernierJourCouvert())->toBe('2026-11-07')
        ->and(bilanLecture()->traites)->toBe(250);

    expect($requetes[0])->toMatchArray([
        'dataset' => 'annonces-commerciales',
        'q' => 'dateparution >= 2026-11-07 AND dateparution <= 2026-11-07',
        'refine.familleavis' => 'collective',
        'rows' => 100,
        'sort' => 'numeroannonce',
    ]);

    $ligne = BodaccAnnouncement::query()->where('annonce_id', 'A20251')->sole();

    expect($ligne->siren)->toBe(SIREN_PROCEDURE)
        ->and($ligne->numero_annonce)->toBe('1')
        ->and($ligne->famille_avis)->toBe('collective')
        ->and($ligne->nature_jugement)->toBe('Jugement 1')
        ->and($ligne->date_jugement->toDateString())->toBe('2025-01-06')
        ->and($ligne->tribunal)->toBe('Greffe du Tribunal de Commerce de Pontoise')
        ->and($ligne->title)->toBe('annonce')
        ->and($ligne->announcement_type)->toBe('annonce')
        ->and($ligne->journal)->toBe('20250010')
        ->and($ligne->date->toDateString())->toBe('2025-01-15')
        ->and($ligne->is_collective_procedure)->toBeTrue()
        ->and($ligne->category)->toBe('other')
        ->and(mb_strlen(BodaccAnnouncement::query()->where('annonce_id', 'A2025249')->sole()->tribunal))->toBe(255)
        ->and(BodaccAnnouncement::query()->where('annonce_id', 'A2025250')->sole()->date_jugement)->toBeNull();
});

test('le dernier jour lu est la veille à l\'heure de Paris', function (): void {
    Date::setTestNow('2026-11-08 23:30:00');
    poserDernierJourCouvert('2026-11-06');
    $requetes = bodaccSimule(fn (): MockResponse => pageBodacc(0));

    expect(Artisan::call(LECTURE_BODACC))->toBe(0)
        ->and(joursDemandes($requetes))->toBe(['2026-11-07', '2026-11-08'])
        ->and(dernierJourCouvert())->toBe('2026-11-08');
});

test('un passage couvre au plus 365 jours', function (): void {
    $requetes = bodaccSimule(fn (): MockResponse => pageBodacc(0));

    expect(Artisan::call(LECTURE_BODACC))->toBe(0)
        ->and($requetes)->toHaveCount(365)
        ->and(dernierJourCouvert())->toBe('2022-12-31');
});

test('un jour au-dessus de 10000 annonces est relu par département', function (): void {
    $parDepartement = [
        '75' => [...annoncesSansRegistre(5000, 'paris'), annonceBodacc(1)],
        '2A' => annoncesSansRegistre(5000, 'corse'),
    ];
    poserDernierJourCouvert('2026-11-06');
    $requetes = bodaccSimule(function (array $parametres) use ($parDepartement): MockResponse {
        if (isset($parametres['refine.numerodepartement'])) {
            return pageDemandee($parDepartement[$parametres['refine.numerodepartement']], $parametres);
        }

        if (($parametres['facet'] ?? null) === 'numerodepartement') {
            return MockResponse::make(['nhits' => 10001, 'records' => [], 'facet_groups' => [
                ['name' => 'familleavis', 'facets' => [['name' => 'collective', 'count' => 10001]]],
                ['name' => 'numerodepartement', 'facets' => [['name' => '75', 'count' => 5001], ['name' => '2A', 'count' => 5000]]],
            ]]);
        }

        return pageBodacc(10001, annoncesSansRegistre(100, 'tout'));
    });

    expect(Artisan::call(LECTURE_BODACC))->toBe(0)
        ->and(dernierJourCouvert())->toBe('2026-11-07')
        ->and(BodaccAnnouncement::query()->count())->toBe(1)
        ->and($requetes[1])->toMatchArray(['rows' => 0, 'facet' => 'numerodepartement'])
        ->and(array_values(array_unique(array_filter(array_column($requetes->getArrayCopy(), 'refine.numerodepartement')))))->toBe(['75', '2A']);
});

test('un département au-dessus de 10000 annonces est un échec et le jour reste à couvrir', function (): void {
    poserDernierJourCouvert('2026-11-06');
    bodaccSimule(function (array $parametres): MockResponse {
        if (($parametres['facet'] ?? null) === 'numerodepartement') {
            return MockResponse::make(['nhits' => 20000, 'records' => [], 'facet_groups' => [
                ['name' => 'numerodepartement', 'facets' => [['name' => '75', 'count' => 10001]]],
            ]]);
        }

        return pageBodacc(isset($parametres['refine.numerodepartement']) ? 10001 : 20000);
    });

    expect(Artisan::call(LECTURE_BODACC))->toBe(1)
        ->and(dernierJourCouvert())->toBe('2026-11-06')
        ->and(BodaccAnnouncement::query()->count())->toBe(0)
        ->and(bilanLecture()->premiereErreur)->toBe('jour 2026-11-07 famille collective département 75 au-dessus de 10000');
});

test('une réponse 500 est un échec, sans ligne, et le jour reste à couvrir', function (): void {
    poserDernierJourCouvert('2026-11-06');
    bodaccSimule(fn (): MockResponse => MockResponse::make(['erreur' => 'panne'], 500));

    expect(Artisan::call(LECTURE_BODACC))->toBe(1)
        ->and(dernierJourCouvert())->toBe('2026-11-06')
        ->and(BodaccAnnouncement::query()->count())->toBe(0)
        ->and(bilanLecture()->echecs)->toBe(1);
});

test('une réponse 404 est un échec compté, sans ligne, et le jour reste à couvrir', function (): void {
    poserDernierJourCouvert('2026-11-06');
    bodaccSimule(fn (): MockResponse => MockResponse::make(['erreur' => 'introuvable'], 404));

    expect(Artisan::call(LECTURE_BODACC))->toBe(1)
        ->and(dernierJourCouvert())->toBe('2026-11-06')
        ->and(BodaccAnnouncement::query()->count())->toBe(0)
        ->and(bilanLecture()->echecs)->toBe(1)
        ->and(bilanLecture()->premiereErreur)->toContain('Appel externe en échec (bodacc)');
});

test('une réponse sans records est un échec, sans ligne', function (): void {
    poserDernierJourCouvert('2026-11-06');
    bodaccSimule(fn (): MockResponse => MockResponse::make(['nhits' => 1]));

    expect(Artisan::call(LECTURE_BODACC))->toBe(1)
        ->and(dernierJourCouvert())->toBe('2026-11-06')
        ->and(BodaccAnnouncement::query()->count())->toBe(0);
});

test('une lecture incomplète est un échec et le jour reste à couvrir', function (): void {
    poserDernierJourCouvert('2026-11-06');
    $annonces = array_map(annonceBodacc(...), range(1, 100));
    bodaccSimule(fn (array $parametres): MockResponse => pageBodacc(150, $parametres['start'] === 0 ? $annonces : array_slice($annonces, 0, 50)));

    expect(Artisan::call(LECTURE_BODACC))->toBe(1)
        ->and(dernierJourCouvert())->toBe('2026-11-06')
        ->and(BodaccAnnouncement::query()->count())->toBe(0)
        ->and(bilanLecture()->premiereErreur)->toContain('100 annonces distinctes lues pour 150');
});

test('un jour n\'est couvert que lu pour ses quatre familles', function (): void {
    poserDernierJourCouvert('2026-11-06');
    $familles = new ArrayObject;
    MockClient::global([
        LireAnnoncesDuJour::class => function (PendingRequest $attente) use ($familles): MockResponse {
            $famille = $attente->query()->get('refine.familleavis');
            $familles->append($famille);

            return $famille === 'vente' ? MockResponse::make(['erreur' => 'panne'], 500) : pageBodacc(0);
        },
    ]);

    expect(Artisan::call(LECTURE_BODACC))->toBe(1)
        ->and(array_values(array_unique($familles->getArrayCopy())))->toBe(['collective', 'modification', 'radiation', 'vente'])
        ->and(dernierJourCouvert())->toBe('2026-11-06');
});

test('la lecture reprend au lendemain du dernier jour couvert', function (): void {
    poserDernierJourCouvert('2026-11-04');
    $requetes = bodaccSimule(fn (): MockResponse => pageBodacc(0));

    Artisan::call(LECTURE_BODACC);

    expect(joursDemandes($requetes))->toBe(['2026-11-05', '2026-11-06', '2026-11-07']);
});

test('le premier passage part du 2022-01-01', function (): void {
    Date::setTestNow('2022-01-03 10:00:00');
    $requetes = bodaccSimule(fn (): MockResponse => pageBodacc(0));

    Artisan::call(LECTURE_BODACC);

    expect(joursDemandes($requetes))->toBe(['2022-01-01', '2022-01-02']);
});

test('une annonce va à l\'entreprise de son SIREN, retirée comprise', function (): void {
    $active = Company::factory()->create(['siren' => SIREN_PROCEDURE]);
    $retiree = Company::factory()->create(['siren' => SIREN_PROCEDURE_AUTRE]);
    $retiree->delete();
    poserDernierJourCouvert('2026-11-06');
    bodaccSimule(fn (array $parametres): MockResponse => pageDemandee([
        annonceBodacc(1),
        annonceBodacc(2, ['registre' => SIREN_PROCEDURE_AUTRE.',732 829 320']),
    ], $parametres));

    Artisan::call(LECTURE_BODACC);

    expect(BodaccAnnouncement::query()->where('annonce_id', 'A20251')->sole()->company_id)->toBe($active->id)
        ->and(BodaccAnnouncement::query()->where('annonce_id', 'A20252')->sole()->company_id)->toBe($retiree->id)
        ->and(Company::withTrashed()->findOrFail($retiree->id)->trashed())->toBeTrue()
        ->and(RattachementEnAttente::query()->count())->toBe(0);
});

test('une annonce d\'un SIREN sans entreprise garde son SIREN et le met en attente', function (): void {
    poserDernierJourCouvert('2026-11-06');
    bodaccSimule(fn (array $parametres): MockResponse => pageDemandee([annonceBodacc(1)], $parametres));

    Artisan::call(LECTURE_BODACC);

    $ligne = BodaccAnnouncement::query()->sole();
    $attente = RattachementEnAttente::query()->sole();

    expect($ligne->company_id)->toBeNull()
        ->and($ligne->siren)->toBe(SIREN_PROCEDURE)
        ->and($attente->siren)->toBe(SIREN_PROCEDURE)
        ->and($attente->domaine)->toBe('procedures');
});

test('une annonce sans registre n\'est pas écrite, n\'est pas un échec et se compte à part', function (): void {
    poserDernierJourCouvert('2026-11-06');
    $sansRegistre = BodaccPayload::record(Arr::except(BodaccPayload::champsProcedure(), 'registre'));
    bodaccSimule(fn (array $parametres): MockResponse => pageDemandee([$sansRegistre], $parametres));

    expect(Artisan::call(LECTURE_BODACC))->toBe(0)
        ->and(Artisan::output())->toContain('annonces sans SIREN : 1')
        ->and(BodaccAnnouncement::query()->count())->toBe(0)
        ->and(RattachementEnAttente::query()->count())->toBe(0)
        ->and(dernierJourCouvert())->toBe('2026-11-07');
});

test('une annonce au SIREN mal formé n\'est pas écrite, n\'est pas un échec et se compte à part', function (): void {
    Log::spy();
    poserDernierJourCouvert('2026-11-06');
    bodaccSimule(fn (array $parametres): MockResponse => pageDemandee([
        annonceBodacc(1, ['registre' => '552100555']),
        annonceBodacc(2),
    ], $parametres));

    expect(Artisan::call(LECTURE_BODACC))->toBe(0)
        ->and(Artisan::output())->toContain('annonces au SIREN mal formé : 1')
        ->and(BodaccAnnouncement::query()->sole()->annonce_id)->toBe('A20252')
        ->and(bilanLecture()->echecs)->toBe(0)
        ->and(bilanLecture()->traites)->toBe(1)
        ->and(RattachementEnAttente::query()->count())->toBe(1)
        ->and(dernierJourCouvert())->toBe('2026-11-07');

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message, array $contexte): bool => str_contains($message, 'SIREN mal formé') && $contexte['annonce'] === 'A20251' && $contexte['siren'] === '552100555')
        ->once();
});

test('une même annonce lue deux fois donne une ligne, inchangée', function (): void {
    Date::setTestNow('2022-01-02 10:00:00');
    bodaccSimule(fn (array $parametres): MockResponse => pageDemandee([annonceBodacc(1)], $parametres));

    Artisan::call(LECTURE_BODACC);
    $ecriteLe = BodaccAnnouncement::query()->sole()->updated_at;

    Date::setTestNow('2022-01-02 18:00:00');
    Artisan::call(LECTURE_BODACC, ['--depuis-le-debut' => true]);

    expect(BodaccAnnouncement::query()->count())->toBe(1)
        ->and(BodaccAnnouncement::query()->sole()->updated_at->equalTo($ecriteLe))->toBeTrue();
});

test('external_id reste le calcul de l\'ancien code', function (): void {
    poserDernierJourCouvert('2026-11-06');
    $champs = BodaccPayload::champsProcedure();
    $champsLongs = BodaccPayload::champsProcedure(['id' => 'LONG', 'listepersonnes' => str_repeat('é', 40000)]);
    bodaccSimule(fn (array $parametres): MockResponse => pageDemandee([BodaccPayload::record($champs), BodaccPayload::record($champsLongs)], $parametres));

    Artisan::call(LECTURE_BODACC);

    $contenu = implode(' | ', [$champs['typeavis_lib'], $champs['familleavis_lib'], $champs['jugement'], $champs['listepersonnes']]);
    $contenuLong = implode(' | ', [$champsLongs['typeavis_lib'], $champsLongs['familleavis_lib'], $champsLongs['jugement'], $champsLongs['listepersonnes']]);
    $ligne = BodaccAnnouncement::query()->where('annonce_id', 'A202500101767')->sole();
    $ligneLongue = BodaccAnnouncement::query()->where('annonce_id', 'LONG')->sole();

    expect($ligne->external_id)->toBe(md5($champs['typeavis'].$champs['dateparution'].$contenu))
        ->and($ligne->content)->toBe($contenu)
        ->and($ligneLongue->external_id)->toBe(md5($champsLongs['typeavis'].$champsLongs['dateparution'].$contenuLong))
        ->and(strlen($ligneLongue->content))->toBeLessThanOrEqual(65535)
        ->and(mb_check_encoding($ligneLongue->content, 'UTF-8'))->toBeTrue();
});

test('une annonce déjà écrite chez une autre entreprise passe à celle de son SIREN, sans doublon', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_PROCEDURE]);
    $autre = Company::factory()->create(['siren' => SIREN_PROCEDURE_AUTRE]);
    $champs = BodaccPayload::champsProcedure();
    $contenu = implode(' | ', [$champs['typeavis_lib'], $champs['familleavis_lib'], $champs['jugement'], $champs['listepersonnes']]);
    $externalId = md5($champs['typeavis'].$champs['dateparution'].$contenu);
    $ancienne = BodaccAnnouncement::query()->create(['company_id' => $autre->id, 'siren' => SIREN_PROCEDURE_AUTRE, 'external_id' => $externalId, 'title' => 'ancienne']);
    poserDernierJourCouvert('2026-11-06');
    bodaccSimule(fn (array $parametres): MockResponse => pageDemandee([BodaccPayload::record($champs)], $parametres));

    expect(Artisan::call(LECTURE_BODACC))->toBe(0);

    expect(BodaccAnnouncement::query()->sole()->only(['id', 'company_id', 'siren', 'title']))->toBe([
        'id' => $ancienne->id,
        'company_id' => $entreprise->id,
        'siren' => SIREN_PROCEDURE,
        'title' => 'annonce',
    ]);
});

test('une entreprise créée ensuite reçoit ses annonces et sort de la file', function (): void {
    poserDernierJourCouvert('2026-11-06');
    bodaccSimule(fn (array $parametres): MockResponse => pageDemandee([
        annonceBodacc(1),
        annonceBodacc(2, ['registre' => SIREN_PROCEDURE_AUTRE]),
        annonceBodacc(3, ['registre' => '443061841']),
    ], $parametres));
    Artisan::call(LECTURE_BODACC);
    $entreprise = Company::factory()->create(['siren' => SIREN_PROCEDURE]);
    $retiree = Company::factory()->create(['siren' => '443061841']);
    $retiree->delete();

    expect(Artisan::call('procedures:rattacher-annonces'))->toBe(0)
        ->and(BodaccAnnouncement::query()->where('annonce_id', 'A20251')->sole()->company_id)->toBe($entreprise->id)
        ->and(BodaccAnnouncement::query()->where('annonce_id', 'A20252')->sole()->company_id)->toBeNull()
        ->and(BodaccAnnouncement::query()->where('annonce_id', 'A20253')->sole()->company_id)->toBe($retiree->id)
        ->and(RattachementEnAttente::query()->pluck('siren')->all())->toBe([SIREN_PROCEDURE_AUTRE]);
});

test('un SIREN mal formé en attente est compté à part, sans faire échouer le rattachement des autres', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_PROCEDURE]);
    BodaccAnnouncement::query()->create(['siren' => '552100555', 'external_id' => 'mal-forme', 'title' => 'mal formé']);
    $valide = BodaccAnnouncement::query()->create(['siren' => SIREN_PROCEDURE, 'external_id' => 'valide', 'title' => 'valide']);

    expect(Artisan::call('procedures:rattacher-annonces'))->toBe(0)
        ->and(Artisan::output())->toContain('annonces au SIREN mal formé : 1')
        ->and($valide->fresh()->company_id)->toBe($entreprise->id)
        ->and(BodaccAnnouncement::query()->where('external_id', 'mal-forme')->sole()->company_id)->toBeNull();
});
