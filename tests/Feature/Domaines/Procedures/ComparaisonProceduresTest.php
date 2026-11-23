<?php

use App\Domaines\Commun\AppelsExternes\Bodacc\LireAnnoncesDuSiren;
use App\Domaines\Commun\Comparaison\Banc;
use App\Domaines\Commun\Comparaison\Rapport;
use App\Domaines\Procedures\Comparaison\ComparaisonProcedures;
use App\Domaines\Procedures\Regles\LectureAnnonce;
use App\Models\BodaccAnnouncement;
use App\Models\Company;
use App\Models\ContactJudiciaire;
use App\Models\DifficultyReason;
use App\Models\ProcedureTimeline;
use App\Models\RattachementEnAttente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Tests\Support\BodaccPayload;

uses(RefreshDatabase::class);

const SIREN_COMPARE = '552100554';
const SIREN_SANS_ENTREPRISE = '732829320';

beforeEach(function (): void {
    Date::setTestNow('2026-11-08 10:00:00');
    Sleep::fake(syncWithCarbon: true);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * @param  array<string, mixed>  $attributs
 */
function entrepriseComparee(array $attributs = []): Company
{
    $entreprise = Company::factory()->create($attributs + [
        'siren' => SIREN_COMPARE,
        'is_target' => false,
        'health_status' => 'unknown',
        'procedure_date' => null,
    ]);

    BodaccAnnouncement::query()->create([
        'company_id' => $entreprise->id,
        'siren' => $entreprise->siren,
        'external_id' => "ancienne-{$entreprise->id}",
        'title' => 'Avis initial',
        'is_collective_procedure' => true,
    ]);

    return $entreprise;
}

/**
 * @param  array<string, mixed>  $champs
 * @return array<string, mixed>
 */
function jugementPublie(string $nature, string $date, string $parution, array $champs = []): array
{
    return BodaccPayload::procedure($champs + [
        'dateparution' => $parution,
        'jugement' => json_encode(['nature' => $nature, 'date' => $date], JSON_UNESCAPED_UNICODE),
    ]);
}

/**
 * @param  list<array<string, mixed>>  $enregistrements
 * @return ArrayObject<int, array<string, mixed>> les paramètres de chaque requête reçue
 */
function bodaccPublie(array $enregistrements): ArrayObject
{
    $requetes = new ArrayObject;

    MockClient::global([
        LireAnnoncesDuSiren::class => function (PendingRequest $attente) use ($enregistrements, $requetes): MockResponse {
            $parametres = $attente->query()->all();
            $requetes->append($parametres);

            return MockResponse::make([
                'nhits' => count($enregistrements),
                'records' => array_slice($enregistrements, $parametres['start'], $parametres['rows']),
            ]);
        },
    ]);

    return $requetes;
}

function comparerLesProcedures(): Rapport
{
    return app(Banc::class)->comparer(app(ComparaisonProcedures::class), 1000, 5);
}

test('l\'échantillon est pris parmi les entreprises à annonces de procédure, ni retirées ni sans SIREN', function (): void {
    $retenue = entrepriseComparee();
    entrepriseComparee(['siren' => SIREN_SANS_ENTREPRISE])->delete();
    entrepriseComparee(['siren' => '']);
    $sansProcedure = Company::factory()->create(['siren' => '443061841']);
    BodaccAnnouncement::query()->create([
        'company_id' => $sansProcedure->id,
        'siren' => $sansProcedure->siren,
        'external_id' => 'hors-procedure',
        'title' => 'Avis initial',
        'is_collective_procedure' => false,
    ]);
    $familleSansDrapeau = Company::factory()->create(['siren' => '356000000']);
    BodaccAnnouncement::query()->create([
        'company_id' => $familleSansDrapeau->id,
        'siren' => $familleSansDrapeau->siren,
        'external_id' => 'famille-sans-drapeau',
        'title' => 'Avis initial',
        'content' => 'Avis initial | Procédures collectives | {}',
        'is_collective_procedure' => false,
    ]);

    $comparaison = app(ComparaisonProcedures::class);

    expect($comparaison->cles(10))->toEqualCanonicalizing([$retenue->id, $familleSansDrapeau->id]);

    entrepriseComparee(['siren' => '542065479']);

    expect($comparaison->cles(1))->toHaveCount(1);
});

test('une cible close par une clôture publiée compte un écart sur is_target', function (): void {
    $entreprise = entrepriseComparee([
        'is_target' => true,
        'health_status' => 'liquidation',
        'procedure_date' => '2025-01-06',
    ]);
    bodaccPublie([
        jugementPublie("Jugement d'ouverture de liquidation judiciaire", '2025-01-06', '2025-01-15'),
        jugementPublie("Jugement de clôture pour insuffisance d'actif", '2025-06-02', '2025-06-10'),
    ]);

    $colonnes = comparerLesProcedures()->colonnes();

    expect($colonnes['is_target'])->toMatchArray(['identiques' => 0, 'differents' => 1])
        ->and($colonnes['is_target']['exemples'])->toBe([[$entreprise->id, '1', '0']])
        ->and($colonnes['health_status']['exemples'])->toBe([[$entreprise->id, 'liquidation', 'unknown']])
        ->and($colonnes['procedure_date']['exemples'])->toBe([[$entreprise->id, '2025-01-06', null]])
        ->and($colonnes['bodacc_announcements']['exemples'])->toBe([[$entreprise->id, '1', '2']])
        ->and($colonnes['procedure_timeline']['exemples'])->toBe([[$entreprise->id, '0', '2']]);
});

test('une annonce de procédure que le nouveau code ne retrouve pas compte un écart, une ligne hors procédure ne compte pas', function (): void {
    $entreprise = entrepriseComparee();
    BodaccAnnouncement::query()->create([
        'company_id' => $entreprise->id,
        'siren' => $entreprise->siren,
        'external_id' => 'hors-procedure',
        'title' => 'Avis initial',
        'is_collective_procedure' => false,
    ]);
    bodaccPublie([]);

    expect(comparerLesProcedures()->colonnes()['bodacc_announcements']['exemples'])->toBe([[$entreprise->id, '1', '0']]);
});

test('avant 2022, seules comptent les annonces déjà en base, même chez une autre entreprise, comme après la bascule', function (): void {
    $ouverture = jugementPublie("Jugement d'ouverture de liquidation judiciaire", '2018-03-05', '2018-03-15');
    $entreprise = entrepriseComparee(['is_target' => true, 'health_status' => 'liquidation', 'procedure_date' => '2018-03-05']);
    $sansSiren = Company::factory()->create(['siren' => '']);
    BodaccAnnouncement::query()->create([
        'company_id' => $sansSiren->id,
        'siren' => $sansSiren->siren,
        'external_id' => LectureAnnonce::procedure($ouverture['fields'])['external_id'],
        'title' => 'Avis initial',
        'is_collective_procedure' => true,
    ]);
    bodaccPublie([
        $ouverture,
        jugementPublie("Jugement de clôture pour insuffisance d'actif", '2019-06-03', '2019-06-12'),
    ]);

    $colonnes = comparerLesProcedures()->colonnes();

    expect($colonnes['is_target'])->toMatchArray(['identiques' => 1, 'differents' => 0])
        ->and($colonnes['bodacc_announcements'])->toMatchArray(['identiques' => 1, 'differents' => 0])
        ->and($colonnes['procedure_timeline']['exemples'])->toBe([[$entreprise->id, '0', '1']]);
});

test('une annonce au SIREN invalide est écartée et comptée, sans mettre l\'entreprise en erreur', function (): void {
    $entreprise = entrepriseComparee();
    bodaccPublie([
        jugementPublie("Jugement d'ouverture de liquidation judiciaire", '2025-01-06', '2025-01-15'),
        jugementPublie("Jugement d'ouverture de liquidation judiciaire", '2025-02-03', '2025-02-10', ['registre' => '123456789']),
    ]);

    $rapport = comparerLesProcedures();

    expect($rapport->clesEnErreur())->toBe(0)
        ->and($rapport->colonnes()['annonces_siren_invalide']['exemples'])->toBe([[$entreprise->id, '0', '1']])
        ->and($rapport->colonnes()['bodacc_announcements'])->toMatchArray(['identiques' => 1, 'differents' => 0])
        ->and($rapport->colonnes()['procedure_timeline']['exemples'])->toBe([[$entreprise->id, '0', '1']]);
});

test('deux annonces du même jour et du même jugement s\'écrivent dans l\'ordre de la tâche de nuit, quel que soit l\'ordre de lecture', function (): void {
    $entreprise = entrepriseComparee();
    $ouverture = jugementPublie("Jugement d'ouverture de liquidation judiciaire", '2025-01-06', '2025-01-15', ['numeroannonce' => 5]);
    $cloture = jugementPublie("Jugement de clôture pour insuffisance d'actif", '2025-01-06', '2025-01-15', ['numeroannonce' => 9]);
    bodaccPublie([$ouverture, $cloture]);

    $premiereLecture = comparerLesProcedures()->colonnes()['is_target'];

    MockClient::destroyGlobal();
    bodaccPublie([$cloture, $ouverture]);

    expect(comparerLesProcedures()->colonnes()['is_target'])->toBe($premiereLecture)
        ->and($premiereLecture)->toMatchArray(['identiques' => 0, 'differents' => 1])
        ->and($premiereLecture['exemples'])->toBe([[$entreprise->id, '0', '1']]);
});

test('la comparaison ne laisse aucune ligne en base ni en attente', function (): void {
    $entreprise = entrepriseComparee();
    $avant = Company::query()->findOrFail($entreprise->id)->getAttributes();
    $publiee = jugementPublie("Jugement d'ouverture de liquidation judiciaire", '2025-01-06', '2025-01-15', [
        'id' => 'A1',
        'jugement' => json_encode([
            'nature' => "Jugement d'ouverture de liquidation judiciaire",
            'date' => '2025-01-06',
            'complementJugement' => 'Difficultés de trésorerie - Liquidateur : Maître Dupont',
        ], JSON_UNESCAPED_UNICODE),
    ]);
    $annonceConnue = BodaccAnnouncement::query()->create([
        'company_id' => $entreprise->id,
        'siren' => $entreprise->siren,
        'external_id' => LectureAnnonce::procedure($publiee['fields'])['external_id'],
        'title' => 'Avis initial',
        'is_collective_procedure' => true,
    ]);
    $annonceAvant = BodaccAnnouncement::query()->findOrFail($annonceConnue->id)->getAttributes();
    bodaccPublie([
        $publiee,
        jugementPublie("Jugement d'ouverture de liquidation judiciaire", '2025-02-03', '2025-02-10', [
            'id' => 'A2',
            'registre' => SIREN_SANS_ENTREPRISE.',732 829 320',
        ]),
    ]);
    $contactsEcrits = 0;
    ContactJudiciaire::created(function () use (&$contactsEcrits): void {
        $contactsEcrits++;
    });

    $colonnes = comparerLesProcedures()->colonnes();

    expect($colonnes['bodacc_announcements']['exemples'])->toBe([[$entreprise->id, '2', '1']])
        ->and($colonnes['is_target']['exemples'])->toBe([[$entreprise->id, '0', '1']])
        ->and($colonnes['procedure_timeline']['exemples'])->toBe([[$entreprise->id, '0', '1']])
        ->and($colonnes['difficulty_reasons']['exemples'])->toBe([[$entreprise->id, '0', '1']])
        ->and($contactsEcrits)->toBe(1)
        ->and(BodaccAnnouncement::query()->count())->toBe(2)
        ->and(BodaccAnnouncement::query()->findOrFail($annonceConnue->id)->getAttributes())->toBe($annonceAvant)
        ->and(ProcedureTimeline::withTrashed()->count())->toBe(0)
        ->and(DifficultyReason::withTrashed()->count())->toBe(0)
        ->and(ContactJudiciaire::query()->count())->toBe(0)
        ->and(RattachementEnAttente::query()->count())->toBe(0)
        ->and(Company::query()->findOrFail($entreprise->id)->getAttributes())->toBe($avant);
});

test('plus de 100 annonces d\'un SIREN se lisent sur deux pages (R13)', function (): void {
    $entreprise = entrepriseComparee();
    $requetes = bodaccPublie(array_map(
        fn (int $rang): array => jugementPublie("Jugement {$rang}", '2025-01-06', '2025-01-15'),
        range(1, 105),
    ));

    $rapport = comparerLesProcedures();

    expect(array_column($requetes->getArrayCopy(), 'start'))->toBe([0, 100])
        ->and($requetes[0])->toMatchArray([
            'dataset' => 'annonces-commerciales',
            'q' => 'registre:'.SIREN_COMPARE,
            'refine.familleavis' => 'collective',
            'rows' => 100,
            'sort' => 'dateparution',
        ])
        ->and($rapport->clesEnErreur())->toBe(0)
        ->and($rapport->colonnes()['bodacc_announcements']['exemples'])->toBe([[$entreprise->id, '1', '105']]);
});

test('une réponse refusée ou incomplète du BODACC met la clé en erreur, sans écriture', function (): void {
    entrepriseComparee();
    MockClient::global([LireAnnoncesDuSiren::class => MockResponse::make(['error' => 'refus'], 400)]);

    expect(Artisan::call('domaines:comparer', ['domaine' => 'procedures']))->toBe(1)
        ->and(Artisan::output())->toContain('Clés en erreur : 1');

    MockClient::destroyGlobal();
    MockClient::global([LireAnnoncesDuSiren::class => MockResponse::make([
        'nhits' => 2,
        'records' => [jugementPublie("Jugement d'ouverture de liquidation judiciaire", '2025-01-06', '2025-01-15')],
    ])]);

    expect(Artisan::call('domaines:comparer', ['domaine' => 'procedures']))->toBe(1)
        ->and(Artisan::output())->toContain('1 annonces distinctes lues pour 2')
        ->and(BodaccAnnouncement::query()->count())->toBe(1)
        ->and(ProcedureTimeline::withTrashed()->count())->toBe(0);
});

test('procedure_type n\'est pas dans le rapport', function (): void {
    entrepriseComparee();
    bodaccPublie([jugementPublie("Jugement d'ouverture de liquidation judiciaire", '2025-01-06', '2025-01-15')]);

    expect(comparerLesProcedures()->colonnes())
        ->toHaveKeys(['is_target', 'health_status', 'procedure_date', 'bodacc_announcements', 'procedure_timeline', 'difficulty_reasons'])
        ->not->toHaveKey('procedure_type');
});
