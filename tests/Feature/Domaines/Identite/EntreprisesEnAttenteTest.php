<?php

use App\Domaines\Commun\AppelsExternes\Insee\LireUniteLegale;
use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Taches\Bilan;
use App\Models\Company;
use App\Models\RattachementEnAttente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Tests\Support\InseePayload;

uses(RefreshDatabase::class);

const TACHE_EN_ATTENTE = 'identite:creer-entreprises-en-attente';

beforeEach(function (): void {
    Date::setTestNow('2026-11-21 10:00:00');
    Sleep::fake(syncWithCarbon: true);
    config(['services.insee.cle' => 'cle-de-test']);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * Met chaque SIREN en attente, une seconde d'écart entre deux, dans l'ordre donné.
 */
function attendreSirens(string ...$sirens): void
{
    foreach ($sirens as $siren) {
        Rattachement::entreprise($siren, 'procedures');
        Date::setTestNow(Date::now()->addSecond());
    }
}

/**
 * L'INSEE connaît chaque SIREN, sans siège à lire, sauf ceux en panne ou introuvables (statut).
 * Rend, dans l'ordre, les SIREN demandés.
 *
 * @param  array<string, int>  $refus  statut rendu par SIREN
 * @return ArrayObject<int, string>
 */
function inseeConnait(array $refus = []): ArrayObject
{
    $demandes = new ArrayObject;

    MockClient::global([
        LireUniteLegale::class => function (PendingRequest $attente) use ($refus, $demandes): MockResponse {
            $siren = substr($attente->getRequest()->resolveEndpoint(), strlen('/siren/'));
            $demandes[] = $siren;

            return isset($refus[$siren])
                ? MockResponse::make(InseePayload::erreur($refus[$siren], 'refus'), $refus[$siren])
                : MockResponse::make(InseePayload::uniteLegale(['siren' => $siren], ['nicSiegeUniteLegale' => null]));
        },
    ]);

    return $demandes;
}

/**
 * @param  ArrayObject<int, string>  $demandes
 * @return list<string> chaque SIREN demandé, une fois, relances comprises
 */
function sirensDemandes(ArrayObject $demandes): array
{
    return array_values(array_unique($demandes->getArrayCopy()));
}

function bilanEnAttente(): Bilan
{
    return Artisan::all()[TACHE_EN_ATTENTE]->bilan();
}

test('un SIREN en attente devient une entreprise `bodacc` à l\'identité INSEE, et reste en attente', function (): void {
    inseeConnait();
    attendreSirens(InseePayload::SIREN);

    expect(Artisan::call(TACHE_EN_ATTENTE))->toBe(0);

    $entreprise = Company::query()->where('siren', InseePayload::SIREN)->sole();

    expect($entreprise->only(['name', 'source', 'status', 'legal_form', 'identite_source']))->toBe([
        'name' => 'EPICERIE DU PORT',
        'source' => 'bodacc',
        'status' => 'active',
        'legal_form' => '5710',
        'identite_source' => 'sirene',
    ])
        ->and($entreprise->identite_maj_le->toDateTimeString())->toBe(Date::now()->toDateTimeString())
        ->and(RattachementEnAttente::query()->pluck('siren')->all())->toBe([InseePayload::SIREN])
        ->and(bilanEnAttente()->traites)->toBe(1);
});

test('un SIREN introuvable ou non diffusible est daté, sans rien créer', function (int $statut): void {
    inseeConnait([InseePayload::SIREN => $statut]);
    attendreSirens(InseePayload::SIREN);

    expect(Artisan::call(TACHE_EN_ATTENTE))->toBe(0)
        ->and(Company::withTrashed()->count())->toBe(0)
        ->and(RattachementEnAttente::query()->sole()->identite_essai_le->toDateTimeString())->toBe(Date::now()->toDateTimeString())
        ->and(bilanEnAttente()->traites)->toBe(1);
})->with(['introuvable' => 404, 'non diffusible' => 403]);

test('un SIREN essayé il y a moins de 30 jours n\'est pas relu, au-delà il l\'est', function (int $joursDepuis, array $attendus): void {
    attendreSirens(InseePayload::SIREN);
    RattachementEnAttente::query()->update(['identite_essai_le' => Date::now()->subDays($joursDepuis)]);
    $demandes = inseeConnait();

    Artisan::call(TACHE_EN_ATTENTE);

    expect(sirensDemandes($demandes))->toBe($attendus);
})->with([
    'il y a 29 jours' => [29, []],
    'il y a 31 jours' => [31, [InseePayload::SIREN]],
]);

test('un échec de l\'INSEE est compté, n\'écrit rien et laisse traiter le SIREN suivant', function (): void {
    $demandes = inseeConnait(['100000009' => 500]);
    attendreSirens('100000009', '111111118');

    expect(Artisan::call(TACHE_EN_ATTENTE))->toBe(1)
        ->and(sirensDemandes($demandes))->toBe(['100000009', '111111118'])
        ->and(Company::withTrashed()->pluck('siren')->all())->toBe(['111111118'])
        ->and(RattachementEnAttente::query()->where('siren', '100000009')->sole()->identite_essai_le)->toBeNull()
        ->and(bilanEnAttente()->echecs)->toBe(1)
        ->and(bilanEnAttente()->traites)->toBe(1);
});

test('trois échecs de suite arrêtent la tâche', function (): void {
    $sirens = ['100000009', '111111118', '122222227', '133333336'];
    $demandes = inseeConnait(array_fill_keys($sirens, 500));
    attendreSirens(...$sirens);

    expect(Artisan::call(TACHE_EN_ATTENTE))->toBe(1)
        ->and(sirensDemandes($demandes))->toBe(array_slice($sirens, 0, 3))
        ->and(bilanEnAttente()->echecs)->toBe(3)
        ->and(Company::withTrashed()->count())->toBe(0);
});

test('une réponse entre deux échecs remet le compte des échecs de suite à zéro', function (): void {
    $sirens = ['100000009', '111111118', '122222227', '133333336', '144444445'];
    $demandes = inseeConnait(['100000009' => 500, '111111118' => 500, '133333336' => 500, '144444445' => 500]);
    attendreSirens(...$sirens);

    expect(Artisan::call(TACHE_EN_ATTENTE))->toBe(1)
        ->and(sirensDemandes($demandes))->toBe($sirens)
        ->and(bilanEnAttente()->echecs)->toBe(4);
});

test('un SIREN déjà doté d\'une entreprise, même retirée, est ignoré', function (bool $retiree): void {
    $demandes = inseeConnait();
    attendreSirens(InseePayload::SIREN);
    $presente = Company::factory()->create(['siren' => InseePayload::SIREN]);

    if ($retiree) {
        $presente->delete();
    }

    expect(Artisan::call(TACHE_EN_ATTENTE))->toBe(0)
        ->and(sirensDemandes($demandes))->toBe([])
        ->and(Company::withTrashed()->count())->toBe(1)
        ->and(bilanEnAttente()->traites)->toBe(0);
})->with(['présente' => false, 'retirée' => true]);

test('un passage lit au plus `--limite` SIREN, dans l\'ordre de la file, et le suivant reprend où il s\'est arrêté', function (): void {
    $demandes = inseeConnait();
    attendreSirens('122222227', '100000009', '111111118');

    expect(Artisan::call(TACHE_EN_ATTENTE, ['--limite' => 2]))->toBe(0)
        ->and(sirensDemandes($demandes))->toBe(['122222227', '100000009']);

    expect(Artisan::call(TACHE_EN_ATTENTE, ['--limite' => 2]))->toBe(0)
        ->and(sirensDemandes($demandes))->toBe(['122222227', '100000009', '111111118']);
});

test('des SIREN en échec sont passés, puis relus au tour suivant de la file', function (): void {
    $demandes = inseeConnait(['100000009' => 500, '111111118' => 500]);
    attendreSirens('100000009', '111111118', '122222227');

    Artisan::call(TACHE_EN_ATTENTE, ['--limite' => 2]);
    expect(sirensDemandes($demandes))->toBe(['100000009', '111111118']);

    $demandes->exchangeArray([]);
    Artisan::call(TACHE_EN_ATTENTE, ['--limite' => 2]);
    expect(sirensDemandes($demandes))->toBe(['122222227']);

    $demandes->exchangeArray([]);
    Artisan::call(TACHE_EN_ATTENTE, ['--limite' => 2]);
    expect(sirensDemandes($demandes))->toBe(['100000009', '111111118']);
});

test('après un arrêt pour panne, le passage suivant reprend au premier des échecs de suite', function (): void {
    $sirens = ['100000009', '111111118', '122222227', '133333336', '144444445'];
    $demandes = inseeConnait(['100000009' => 500, '122222227' => 500, '133333336' => 500, '144444445' => 500]);
    attendreSirens(...$sirens);

    expect(Artisan::call(TACHE_EN_ATTENTE))->toBe(1)
        ->and(sirensDemandes($demandes))->toBe($sirens);

    MockClient::destroyGlobal();
    $relues = inseeConnait();

    expect(Artisan::call(TACHE_EN_ATTENTE))->toBe(0)
        ->and(sirensDemandes($relues))->toBe(array_slice($sirens, 2));
});

test('une panne de la base sur un SIREN compte parmi les échecs de suite', function (): void {
    inseeConnait();
    attendreSirens('100000009', '111111118', '122222227', '133333336');
    Company::creating(function (): void {
        throw new RuntimeException('base en panne');
    });

    expect(Artisan::call(TACHE_EN_ATTENTE))->toBe(1)
        ->and(bilanEnAttente()->echecs)->toBe(3)
        ->and(bilanEnAttente()->premiereErreur)->toBe('base en panne');
});

test('une limite qui n\'est pas un entier positif est un échec, sans appel', function (string $limite): void {
    $demandes = inseeConnait();
    attendreSirens(InseePayload::SIREN);

    expect(Artisan::call(TACHE_EN_ATTENTE, ['--limite' => $limite]))->toBe(1)
        ->and(sirensDemandes($demandes))->toBe([]);
})->with(['zéro' => '0', 'texte' => 'tout']);

test('un SIREN en attente pour deux domaines est lu une fois, et daté sur ses deux lignes', function (): void {
    $demandes = inseeConnait([InseePayload::SIREN => 404]);
    Rattachement::entreprise(InseePayload::SIREN, 'procedures');
    Rattachement::entreprise(InseePayload::SIREN, 'finances');

    expect(Artisan::call(TACHE_EN_ATTENTE))->toBe(0)
        ->and($demandes->getArrayCopy())->toBe([InseePayload::SIREN])
        ->and(bilanEnAttente()->traites)->toBe(1)
        ->and(RattachementEnAttente::query()->whereNull('identite_essai_le')->count())->toBe(0);
});

test('une relance n\'écrit rien de plus', function (): void {
    $demandes = inseeConnait([InseePayload::SIREN => 404]);
    attendreSirens(InseePayload::SIREN, '100000009');

    Artisan::call(TACHE_EN_ATTENTE);
    $entreprise = Company::query()->where('siren', '100000009')->sole();
    $essai = RattachementEnAttente::query()->where('siren', InseePayload::SIREN)->sole()->identite_essai_le;

    Date::setTestNow(Date::now()->addHour());

    expect(Artisan::call(TACHE_EN_ATTENTE))->toBe(0)
        ->and($demandes->getArrayCopy())->toBe([InseePayload::SIREN, '100000009'])
        ->and(Company::withTrashed()->count())->toBe(1)
        ->and($entreprise->fresh()->identite_maj_le->toDateTimeString())->toBe($entreprise->identite_maj_le->toDateTimeString())
        ->and(RattachementEnAttente::query()->where('siren', InseePayload::SIREN)->sole()->identite_essai_le->toDateTimeString())->toBe($essai->toDateTimeString());
});

test('un échec de l\'INSEE est journalisé avec le SIREN', function (): void {
    Log::spy();
    inseeConnait([InseePayload::SIREN => 500]);
    attendreSirens(InseePayload::SIREN);

    Artisan::call(TACHE_EN_ATTENTE);

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $contexte): bool => $message === 'Tâche '.TACHE_EN_ATTENTE.' : échec'
        && $contexte['siren'] === InseePayload::SIREN)->once();
});

test('la tâche est de la chaîne `identite`, sans dépendance', function (): void {
    $tache = Artisan::all()[TACHE_EN_ATTENTE];

    expect($tache->chaine())->toBe('identite')
        ->and($tache->apres())->toBe([]);
});
