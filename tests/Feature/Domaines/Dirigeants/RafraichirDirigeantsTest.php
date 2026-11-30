<?php

use App\Domaines\Procedures\Taches\LireAnnoncesBodacc;
use App\Models\BodaccScan;
use App\Models\Company;
use App\Models\CompanyOfficer;
use App\Models\RneEntreprise;
use App\Models\SireneEntreprise;
use App\Models\TacheAvancement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Support\BodaccPayload;
use Tests\Support\RneMock;
use Tests\Support\RnePayload;

/**
 * Tâches d'appel au RNE : `dirigeants:rafraichir-modifies` (par jour d'annonce) et
 * `dirigeants:rafraichir-cibles` (par clé, en deux phases) (ADR-015).
 */
uses(RefreshDatabase::class);

const TACHE_MODIFIES = 'dirigeants:rafraichir-modifies';
const TACHE_CIBLES = 'dirigeants:rafraichir-cibles';
const SIREN_UN = '100000009';
const SIREN_DEUX = '100000017';
const SIREN_TROIS = '100000025';
const SIREN_QUATRE = '100000033';
const SIREN_CINQ = '100000041';

beforeEach(function (): void {
    // 11 h à Paris : la veille est le 2026-11-28.
    Date::setTestNow('2026-11-29 10:00:00');
    Sleep::fake(syncWithCarbon: true);
    // La lecture du BODACC a couvert la veille : `rafraichir-modifies` peut couvrir le même jour.
    TacheAvancement::query()->create(['tache' => LireAnnoncesBodacc::NOM, 'position' => '2026-11-28']);
    config(['services.inpi.username' => 'identifiant-de-test', 'services.inpi.password' => 'mot-de-passe-de-test']);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

function ficheDeLaDirection(string $nom = 'Dupont'): MockResponse
{
    return MockResponse::make(RnePayload::fiche([RnePayload::pouvoir($nom, ['Jean'], '30', '1965-04', ['dateEffet' => '2018-03-12'])]));
}

function modificationDeDirection(string $siren, string $jour = '2026-11-28', string $texte = 'Changement de gérant'): BodaccScan
{
    return BodaccScan::factory()->create([
        'siren' => $siren,
        'type_annonce' => 'modification',
        'date_publication' => $jour,
        'bodacc_raw' => json_decode(BodaccPayload::rawModification($texte), true),
    ]);
}

function entrepriseSuivie(string $siren, array $attributs = []): Company
{
    return Company::factory()->create($attributs + ['siren' => $siren, 'is_target' => false]);
}

function positionDe(string $tache): ?string
{
    return TacheAvancement::query()->where('tache', $tache)->value('position');
}

// ─── dirigeants:rafraichir-modifies ────────────────────────────────────────────

test('sans position, elle part de la veille : une annonce plus ancienne n\'est pas lue', function (): void {
    entrepriseSuivie(SIREN_UN);
    entrepriseSuivie(SIREN_DEUX);
    modificationDeDirection(SIREN_UN, '2026-11-28');
    modificationDeDirection(SIREN_DEUX, '2026-11-20');
    RneMock::parSiren([SIREN_UN => ficheDeLaDirection(), SIREN_DEUX => ficheDeLaDirection('Martin')]);

    expect(Artisan::call(TACHE_MODIFIES))->toBe(0)
        ->and(RneMock::sirenLus())->toBe([SIREN_UN])
        ->and(CompanyOfficer::query()->sole()->name)->toBe('Jean Dupont')
        ->and(positionDe(TACHE_MODIFIES))->toBe('2026-11-28');
});

test('seules les annonces dont le texte cite la direction sont lues, sans égard à la casse', function (string $texte, bool $lue): void {
    entrepriseSuivie(SIREN_UN);
    modificationDeDirection(SIREN_UN, texte: $texte);
    RneMock::parSiren([SIREN_UN => ficheDeLaDirection()]);

    Artisan::call(TACHE_MODIFIES);

    expect(RneMock::sirenLus())->toBe($lue ? [SIREN_UN] : [])
        ->and(positionDe(TACHE_MODIFIES))->toBe('2026-11-28');
})->with([
    'gérant en capitales' => ['NOMINATION DU GÉRANT', true],
    'président' => ['Nomination d\'un Président', true],
    'dirigeant' => ['Changement de dirigeant', true],
    'administration' => ['Conseil d\'administration', true],
    'représentant' => ['Nouveau représentant légal', true],
    'adresse' => ['Transfert du siège social', false],
    'nom commercial' => ['Modification survenue sur le nom commercial.', false],
]);

test('seules les modifications sont lues : ni radiation, ni cession', function (string $type): void {
    entrepriseSuivie(SIREN_UN);
    modificationDeDirection(SIREN_UN)->update(['type_annonce' => $type]);
    RneMock::parSiren([SIREN_UN => ficheDeLaDirection()]);

    Artisan::call(TACHE_MODIFIES);

    expect(RneMock::sirenLus())->toBe([]);
})->with(['radiation', 'cession_fonds']);

test('un SIREN hors du périmètre suivi n\'est pas lu, un employeur du stock l\'est', function (): void {
    modificationDeDirection(SIREN_UN);
    modificationDeDirection(SIREN_DEUX);
    SireneEntreprise::query()->create(['siren' => SIREN_DEUX, 'est_employeur' => true]);
    RneMock::parSiren([SIREN_UN => ficheDeLaDirection(), SIREN_DEUX => ficheDeLaDirection('Martin')]);

    Artisan::call(TACHE_MODIFIES);

    expect(RneMock::sirenLus())->toBe([SIREN_DEUX]);
});

test('un jour couvert ne se relit pas, le jour suivant se couvre après lui', function (): void {
    entrepriseSuivie(SIREN_UN);
    modificationDeDirection(SIREN_UN, '2026-11-28');
    RneMock::parSiren([SIREN_UN => ficheDeLaDirection()]);

    Artisan::call(TACHE_MODIFIES);
    Artisan::call(TACHE_MODIFIES);

    expect(RneMock::sirenLus())->toBe([SIREN_UN]);

    Date::setTestNow('2026-11-30 10:00:00');
    TacheAvancement::query()->where('tache', LireAnnoncesBodacc::NOM)->update(['position' => '2026-11-29']);
    entrepriseSuivie(SIREN_DEUX);
    modificationDeDirection(SIREN_DEUX, '2026-11-29');
    RneMock::parSiren([SIREN_DEUX => ficheDeLaDirection('Martin')]);

    Artisan::call(TACHE_MODIFIES);

    expect(RneMock::sirenLus())->toBe([SIREN_DEUX])
        ->and(positionDe(TACHE_MODIFIES))->toBe('2026-11-29');
});

test('un passage manqué se rattrape : les jours après le dernier couvert se lisent dans l\'ordre', function (): void {
    entrepriseSuivie(SIREN_UN);
    entrepriseSuivie(SIREN_DEUX);
    entrepriseSuivie(SIREN_TROIS);
    modificationDeDirection(SIREN_UN, '2026-11-25');
    modificationDeDirection(SIREN_DEUX, '2026-11-26');
    modificationDeDirection(SIREN_TROIS, '2026-11-28');
    TacheAvancement::query()->create(['tache' => TACHE_MODIFIES, 'position' => '2026-11-24']);
    RneMock::parSiren([SIREN_UN => ficheDeLaDirection(), SIREN_DEUX => ficheDeLaDirection('Martin'), SIREN_TROIS => ficheDeLaDirection('Durand')]);

    expect(Artisan::call(TACHE_MODIFIES))->toBe(0)
        ->and(RneMock::sirenLus())->toBe([SIREN_UN, SIREN_DEUX, SIREN_TROIS])
        ->and(positionDe(TACHE_MODIFIES))->toBe('2026-11-28');
});

test('un SIREN introuvable est daté et n\'empêche pas de couvrir le jour, sans échec', function (): void {
    entrepriseSuivie(SIREN_UN);
    entrepriseSuivie(SIREN_DEUX);
    modificationDeDirection(SIREN_UN);
    modificationDeDirection(SIREN_DEUX);
    RneMock::parSiren([SIREN_DEUX => ficheDeLaDirection()]);

    expect(Artisan::call(TACHE_MODIFIES))->toBe(0)
        ->and(RneEntreprise::query()->where('siren', SIREN_UN)->sole()->rne_introuvable_le->toDateTimeString())->toBe('2026-11-29 10:00:00')
        ->and(positionDe(TACHE_MODIFIES))->toBe('2026-11-28');
});

test('une fiche refusée est un échec compté, mais le jour se couvre', function (): void {
    entrepriseSuivie(SIREN_UN);
    entrepriseSuivie(SIREN_DEUX);
    modificationDeDirection(SIREN_UN);
    modificationDeDirection(SIREN_DEUX);
    RneMock::parSiren([SIREN_UN => MockResponse::make(['siren' => SIREN_UN]), SIREN_DEUX => ficheDeLaDirection()]);

    expect(Artisan::call(TACHE_MODIFIES))->toBe(1)
        ->and(Artisan::all()[TACHE_MODIFIES]->bilan()->echecs)->toBe(1)
        ->and(Artisan::all()[TACHE_MODIFIES]->bilan()->traites)->toBe(1)
        ->and(CompanyOfficer::query()->sole()->siren)->toBe(SIREN_DEUX)
        ->and(positionDe(TACHE_MODIFIES))->toBe('2026-11-28');
});

test('un SIREN mal formé est compté à part, sans échec, et le jour se couvre', function (): void {
    entrepriseSuivie('123456789');
    modificationDeDirection('123456789');
    RneMock::parSiren([]);

    expect(Artisan::call(TACHE_MODIFIES))->toBe(0)
        ->and(Artisan::output())->toContain('SIREN mal formés : 1')
        ->and(RneMock::sirenLus())->toBe([])
        ->and(positionDe(TACHE_MODIFIES))->toBe('2026-11-28');
});

test('une panne laisse le jour ouvert, et ses SIREN déjà lus ne se relisent pas au passage suivant', function (): void {
    entrepriseSuivie(SIREN_UN);
    entrepriseSuivie(SIREN_DEUX);
    modificationDeDirection(SIREN_UN);
    modificationDeDirection(SIREN_DEUX);
    RneMock::parSiren([SIREN_UN => ficheDeLaDirection(), SIREN_DEUX => MockResponse::make([], 503)]);

    expect(Artisan::call(TACHE_MODIFIES))->toBe(1)
        ->and(positionDe(TACHE_MODIFIES))->toBeNull();

    RneMock::parSiren([SIREN_UN => ficheDeLaDirection(), SIREN_DEUX => ficheDeLaDirection('Martin')]);

    expect(Artisan::call(TACHE_MODIFIES))->toBe(0)
        ->and(RneMock::sirenLus())->toBe([SIREN_DEUX])
        ->and(positionDe(TACHE_MODIFIES))->toBe('2026-11-28');
});

test('la coupure arrête le passage sur un seul échec et laisse le jour ouvert', function (): void {
    foreach ([SIREN_UN, SIREN_DEUX, SIREN_TROIS] as $siren) {
        entrepriseSuivie($siren);
        modificationDeDirection($siren);
    }

    RneMock::parSiren([SIREN_UN => ficheDeLaDirection(), SIREN_DEUX => MockResponse::make([], 401), SIREN_TROIS => ficheDeLaDirection('Durand')]);

    expect(Artisan::call(TACHE_MODIFIES))->toBe(1)
        ->and(Artisan::all()[TACHE_MODIFIES]->bilan()->echecs)->toBe(1)
        ->and(RneMock::sirenLus())->toBe([SIREN_UN, SIREN_DEUX, SIREN_DEUX])
        ->and(positionDe(TACHE_MODIFIES))->toBeNull();

    RneMock::parSiren([SIREN_DEUX => ficheDeLaDirection('Martin'), SIREN_TROIS => ficheDeLaDirection('Durand')]);

    expect(Artisan::call(TACHE_MODIFIES))->toBe(0)
        ->and(RneMock::sirenLus())->toBe([SIREN_DEUX, SIREN_TROIS])
        ->and(positionDe(TACHE_MODIFIES))->toBe('2026-11-28');
});

test('--limite borne les fiches lues : le jour reste ouvert, le passage suivant lit le reste', function (): void {
    foreach ([SIREN_UN, SIREN_DEUX, SIREN_TROIS] as $siren) {
        entrepriseSuivie($siren);
        modificationDeDirection($siren);
    }

    RneMock::parSiren([SIREN_UN => ficheDeLaDirection(), SIREN_DEUX => ficheDeLaDirection('Martin'), SIREN_TROIS => ficheDeLaDirection('Durand')]);

    Artisan::call(TACHE_MODIFIES, ['--limite' => 2]);

    expect(RneMock::sirenLus())->toBe([SIREN_UN, SIREN_DEUX])
        ->and(positionDe(TACHE_MODIFIES))->toBeNull();

    Artisan::call(TACHE_MODIFIES, ['--limite' => 2]);

    expect(RneMock::sirenLus())->toBe([SIREN_UN, SIREN_DEUX, SIREN_TROIS])
        ->and(positionDe(TACHE_MODIFIES))->toBe('2026-11-28');
});

test('trois pannes de suite arrêtent le passage', function (): void {
    foreach ([SIREN_UN, SIREN_DEUX, SIREN_TROIS, SIREN_QUATRE, SIREN_CINQ] as $siren) {
        entrepriseSuivie($siren);
        modificationDeDirection($siren);
    }

    RneMock::parSiren(array_fill_keys([SIREN_UN, SIREN_DEUX, SIREN_TROIS, SIREN_QUATRE, SIREN_CINQ], MockResponse::make([], 503)));

    expect(Artisan::call(TACHE_MODIFIES))->toBe(1)
        ->and(Artisan::all()[TACHE_MODIFIES]->bilan()->echecs)->toBe(3)
        ->and(Artisan::output())->toContain('Arrêt après 3 échecs de suite')
        ->and(positionDe(TACHE_MODIFIES))->toBeNull();
});

test('une limite qui n\'est pas un entier positif est un échec, sans appel (modifies)', function (): void {
    expect(Artisan::call(TACHE_MODIFIES, ['--limite' => '0']))->toBe(1);
});

test('les deux tâches d\'appel au RNE ne déclarent aucune chaîne', function (string $tache): void {
    expect(Artisan::all()[$tache]->chaine())->toBeNull()
        ->and(Artisan::all()[$tache]->apres())->toBe([]);
})->with([TACHE_MODIFIES, TACHE_CIBLES]);

// ─── dirigeants:rafraichir-cibles ──────────────────────────────────────────────

/**
 * @param  array<string, mixed>  $attributs
 */
function cibleSuivie(string $siren, array $attributs = []): Company
{
    return entrepriseSuivie($siren, ['is_target' => true] + $attributs);
}

test('les cibles se lisent avant les autres entreprises, et la position dit la phase', function (): void {
    $autre = entrepriseSuivie(SIREN_UN);
    $cible = cibleSuivie(SIREN_DEUX);
    RneMock::parSiren([SIREN_UN => ficheDeLaDirection(), SIREN_DEUX => ficheDeLaDirection('Martin')]);

    Artisan::call(TACHE_CIBLES, ['--limite' => 1]);

    expect(RneMock::sirenLus())->toBe([SIREN_DEUX])
        ->and(positionDe(TACHE_CIBLES))->toBe("cibles:{$cible->id}");

    Artisan::call(TACHE_CIBLES, ['--limite' => 1]);

    expect(RneMock::sirenLus())->toBe([SIREN_DEUX, SIREN_UN])
        ->and(positionDe(TACHE_CIBLES))->toBe("autres:{$autre->id}");
});

test('une phase finie passe à la suivante avec la limite qui reste, la dernière finie, le passage suivant repart des cibles', function (): void {
    entrepriseSuivie(SIREN_UN);
    cibleSuivie(SIREN_DEUX);
    RneMock::parSiren([SIREN_UN => ficheDeLaDirection(), SIREN_DEUX => ficheDeLaDirection('Martin')]);

    expect(Artisan::call(TACHE_CIBLES))->toBe(0)
        ->and(RneMock::sirenLus())->toBe([SIREN_DEUX, SIREN_UN])
        ->and(positionDe(TACHE_CIBLES))->toBeNull();

    Artisan::call(TACHE_CIBLES);

    // Les autres ont maintenant un mandat rne : seules les cibles se relisent.
    expect(RneMock::sirenLus())->toBe([SIREN_DEUX, SIREN_UN, SIREN_DEUX]);
});

test('la limite se partage entre les deux phases', function (): void {
    entrepriseSuivie(SIREN_UN);
    cibleSuivie(SIREN_DEUX);
    cibleSuivie(SIREN_TROIS);
    RneMock::parSiren([SIREN_UN => ficheDeLaDirection(), SIREN_DEUX => ficheDeLaDirection('Martin'), SIREN_TROIS => ficheDeLaDirection('Durand')]);

    Artisan::call(TACHE_CIBLES, ['--limite' => 3]);

    expect(RneMock::sirenLus())->toBe([SIREN_DEUX, SIREN_TROIS, SIREN_UN]);
});

test('une autre entreprise qui a déjà un mandat rne n\'est pas relue', function (): void {
    $lue = entrepriseSuivie(SIREN_UN);
    entrepriseSuivie(SIREN_DEUX);
    CompanyOfficer::factory()->for($lue)->create(['siren' => SIREN_UN, 'dirigeants_source' => 'rne', 'source' => 'rne']);
    RneMock::parSiren([SIREN_UN => ficheDeLaDirection(), SIREN_DEUX => ficheDeLaDirection('Martin')]);

    Artisan::call(TACHE_CIBLES);

    expect(RneMock::sirenLus())->toBe([SIREN_DEUX]);
});

test('une entreprise retirée ou sans SIREN n\'est pas lue', function (): void {
    entrepriseSuivie(SIREN_UN)->delete();
    Company::factory()->create(['siren' => '', 'is_target' => true]);
    RneMock::parSiren([]);

    expect(Artisan::call(TACHE_CIBLES))->toBe(0)
        ->and(RneMock::sirenLus())->toBe([]);
});

test('un SIREN introuvable n\'est réessayé qu\'après 30 jours', function (): void {
    cibleSuivie(SIREN_UN);
    RneMock::parSiren([]);

    Artisan::call(TACHE_CIBLES);

    expect(RneMock::sirenLus())->toBe([SIREN_UN])
        ->and(Artisan::all()[TACHE_CIBLES]->bilan()->echecs)->toBe(0);

    Date::setTestNow('2026-12-27 10:00:00');
    Artisan::call(TACHE_CIBLES);

    expect(RneMock::sirenLus())->toBe([SIREN_UN]);

    Date::setTestNow('2026-12-29 10:01:00');
    Artisan::call(TACHE_CIBLES);

    expect(RneMock::sirenLus())->toBe([SIREN_UN, SIREN_UN]);
});

test('un SIREN mal formé est passé sans compter dans la limite, ni échec', function (): void {
    cibleSuivie('123456789');
    cibleSuivie(SIREN_UN);
    RneMock::parSiren([SIREN_UN => ficheDeLaDirection()]);

    expect(Artisan::call(TACHE_CIBLES, ['--limite' => 1]))->toBe(0)
        ->and(RneMock::sirenLus())->toBe([SIREN_UN])
        ->and(Artisan::output())->toContain('SIREN mal formés : 1');
});

test('une fiche refusée est un échec compté, qui n\'arrête pas le passage', function (): void {
    foreach ([SIREN_UN, SIREN_DEUX, SIREN_TROIS, SIREN_QUATRE] as $siren) {
        cibleSuivie($siren);
    }

    RneMock::parSiren([
        SIREN_UN => MockResponse::make(['siren' => SIREN_UN]),
        SIREN_DEUX => MockResponse::make(['siren' => SIREN_DEUX]),
        SIREN_TROIS => MockResponse::make(['siren' => SIREN_TROIS]),
        SIREN_QUATRE => ficheDeLaDirection(),
    ]);

    expect(Artisan::call(TACHE_CIBLES))->toBe(1)
        ->and(Artisan::all()[TACHE_CIBLES]->bilan()->echecs)->toBe(3)
        ->and(RneMock::sirenLus())->toBe([SIREN_UN, SIREN_DEUX, SIREN_TROIS, SIREN_QUATRE])
        ->and(CompanyOfficer::query()->sole()->siren)->toBe(SIREN_QUATRE);
});

test('trois pannes de suite arrêtent le passage, qui reprend à la première', function (): void {
    foreach ([SIREN_UN, SIREN_DEUX, SIREN_TROIS, SIREN_QUATRE] as $siren) {
        cibleSuivie($siren);
    }

    RneMock::parSiren(array_fill_keys([SIREN_UN, SIREN_DEUX, SIREN_TROIS, SIREN_QUATRE], MockResponse::make([], 503)));

    expect(Artisan::call(TACHE_CIBLES))->toBe(1)
        ->and(Artisan::all()[TACHE_CIBLES]->bilan()->echecs)->toBe(3)
        ->and(Artisan::output())->toContain('Arrêt après 3 échecs de suite');

    RneMock::parSiren(array_fill_keys([SIREN_UN, SIREN_DEUX, SIREN_TROIS, SIREN_QUATRE], ficheDeLaDirection()));
    Artisan::call(TACHE_CIBLES);

    expect(RneMock::sirenLus())->toBe([SIREN_UN, SIREN_DEUX, SIREN_TROIS, SIREN_QUATRE]);
});

test('la coupure arrête le passage sur un seul échec, et le suivant reprend au même point', function (): void {
    $premiere = cibleSuivie(SIREN_UN);
    cibleSuivie(SIREN_DEUX);
    cibleSuivie(SIREN_TROIS);

    RneMock::parSiren([SIREN_UN => ficheDeLaDirection(), SIREN_DEUX => MockResponse::make([], 401), SIREN_TROIS => ficheDeLaDirection('Durand')]);

    expect(Artisan::call(TACHE_CIBLES))->toBe(1)
        ->and(Artisan::all()[TACHE_CIBLES]->bilan()->echecs)->toBe(1)
        ->and(RneMock::sirenLus())->toBe([SIREN_UN, SIREN_DEUX, SIREN_DEUX])
        ->and(positionDe(TACHE_CIBLES))->toBe("cibles:{$premiere->id}");

    RneMock::parSiren([SIREN_DEUX => ficheDeLaDirection('Martin'), SIREN_TROIS => ficheDeLaDirection('Durand')]);

    expect(Artisan::call(TACHE_CIBLES))->toBe(0)
        ->and(RneMock::sirenLus())->toBe([SIREN_DEUX, SIREN_TROIS]);
});

test('--depuis-le-debut efface la position', function (): void {
    $cible = cibleSuivie(SIREN_UN);
    cibleSuivie(SIREN_DEUX);
    RneMock::parSiren([SIREN_UN => ficheDeLaDirection(), SIREN_DEUX => ficheDeLaDirection('Martin')]);

    Artisan::call(TACHE_CIBLES, ['--limite' => 1]);

    expect(positionDe(TACHE_CIBLES))->toBe("cibles:{$cible->id}");

    Artisan::call(TACHE_CIBLES, ['--limite' => 1, '--depuis-le-debut' => true]);

    expect(RneMock::sirenLus())->toBe([SIREN_UN, SIREN_UN]);
});

test('une limite qui n\'est pas un entier positif est un échec, sans appel (cibles)', function (): void {
    cibleSuivie(SIREN_UN);

    expect(Artisan::call(TACHE_CIBLES, ['--limite' => 'tout']))->toBe(1);
});

test('un jour que la lecture du BODACC n\'a pas couvert reste ouvert', function (): void {
    entrepriseSuivie(SIREN_UN);
    modificationDeDirection(SIREN_UN);
    TacheAvancement::query()->where('tache', LireAnnoncesBodacc::NOM)->update(['position' => '2026-11-27']);
    RneMock::parSiren([SIREN_UN => ficheDeLaDirection()]);

    expect(Artisan::call(TACHE_MODIFIES))->toBe(0)
        ->and(RneMock::sirenLus())->toBe([])
        ->and(positionDe(TACHE_MODIFIES))->toBeNull();

    TacheAvancement::query()->where('tache', LireAnnoncesBodacc::NOM)->update(['position' => '2026-11-28']);

    Artisan::call(TACHE_MODIFIES);

    expect(RneMock::sirenLus())->toBe([SIREN_UN])
        ->and(positionDe(TACHE_MODIFIES))->toBe('2026-11-28');
});

test('sans lecture du BODACC, aucun jour n\'est couvert et l\'absence est un échec visible', function (): void {
    TacheAvancement::query()->where('tache', LireAnnoncesBodacc::NOM)->delete();
    entrepriseSuivie(SIREN_UN);
    modificationDeDirection(SIREN_UN);
    RneMock::parSiren([SIREN_UN => ficheDeLaDirection()]);

    expect(Artisan::call(TACHE_MODIFIES))->toBe(1)
        ->and(Artisan::all()[TACHE_MODIFIES]->bilan()->echecs)->toBe(1)
        ->and(Artisan::all()[TACHE_MODIFIES]->bilan()->premiereErreur)->toContain(LireAnnoncesBodacc::NOM)
        ->and(RneMock::sirenLus())->toBe([])
        ->and(positionDe(TACHE_MODIFIES))->toBeNull();
});

test('une fiche dont formality.content est nul est un échec compté, pas une panne (modifies)', function (): void {
    foreach ([SIREN_UN, SIREN_DEUX, SIREN_TROIS, SIREN_QUATRE] as $siren) {
        entrepriseSuivie($siren);
        modificationDeDirection($siren);
    }

    RneMock::parSiren(array_fill_keys([SIREN_UN, SIREN_DEUX, SIREN_TROIS, SIREN_QUATRE], MockResponse::make(['formality' => ['content' => null]])));

    expect(Artisan::call(TACHE_MODIFIES))->toBe(1)
        ->and(Artisan::all()[TACHE_MODIFIES]->bilan()->echecs)->toBe(4)
        ->and(positionDe(TACHE_MODIFIES))->toBe('2026-11-28');
});

test('une fiche dont formality.content est nul est un échec compté, pas une panne (cibles)', function (): void {
    foreach ([SIREN_UN, SIREN_DEUX, SIREN_TROIS, SIREN_QUATRE] as $siren) {
        cibleSuivie($siren);
    }

    RneMock::parSiren(array_fill_keys([SIREN_UN, SIREN_DEUX, SIREN_TROIS, SIREN_QUATRE], MockResponse::make(['formality' => ['content' => null]])));

    expect(Artisan::call(TACHE_CIBLES))->toBe(1)
        ->and(Artisan::all()[TACHE_CIBLES]->bilan()->echecs)->toBe(4)
        ->and(RneMock::sirenLus())->toBe([SIREN_UN, SIREN_DEUX, SIREN_TROIS, SIREN_QUATRE]);
});

test('chaque entreprise lue n\'est comptée qu\'une fois (cibles)', function (): void {
    cibleSuivie(SIREN_UN);
    entrepriseSuivie(SIREN_DEUX);
    RneMock::parSiren([SIREN_UN => ficheDeLaDirection(), SIREN_DEUX => ficheDeLaDirection('Martin')]);

    Artisan::call(TACHE_CIBLES);

    expect(Artisan::all()[TACHE_CIBLES]->bilan()->traites)->toBe(2);
});

test('les fiches sans diffusionCommerciale se comptent, pour déceler un chemin faux', function (): void {
    cibleSuivie(SIREN_UN);
    cibleSuivie(SIREN_DEUX);
    RneMock::parSiren([
        SIREN_UN => ficheDeLaDirection(),
        SIREN_DEUX => MockResponse::make(['formality' => ['content' => RnePayload::fiche()['formality']['content']]]),
    ]);

    Artisan::call(TACHE_CIBLES);

    expect(Artisan::output())->toContain('fiches sans diffusionCommerciale : 1');
});

test('un SIREN mal formé ne consomme pas la limite : le valide du même jour est lu et le jour couvert (modifies)', function (): void {
    entrepriseSuivie('100000001');
    entrepriseSuivie(SIREN_UN);
    modificationDeDirection('100000001');
    modificationDeDirection(SIREN_UN);
    RneMock::parSiren([SIREN_UN => ficheDeLaDirection()]);

    expect(Artisan::call(TACHE_MODIFIES, ['--limite' => 1]))->toBe(0)
        ->and(RneMock::sirenLus())->toBe([SIREN_UN])
        ->and(positionDe(TACHE_MODIFIES))->toBe('2026-11-28');
});

test('sans lecture du BODACC, une position déjà écrite ne fait couvrir aucun jour', function (): void {
    TacheAvancement::query()->where('tache', LireAnnoncesBodacc::NOM)->delete();
    TacheAvancement::query()->create(['tache' => TACHE_MODIFIES, 'position' => '2026-11-20']);
    entrepriseSuivie(SIREN_UN);
    modificationDeDirection(SIREN_UN, '2026-11-25');
    RneMock::parSiren([SIREN_UN => ficheDeLaDirection()]);

    expect(Artisan::call(TACHE_MODIFIES))->toBe(1)
        ->and(RneMock::sirenLus())->toBe([])
        ->and(positionDe(TACHE_MODIFIES))->toBe('2026-11-20');
});
