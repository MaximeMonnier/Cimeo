<?php

use App\Domaines\Commun\AppelsExternes\Annuaire\ChercherEntreprises;
use App\Domaines\Dirigeants\Ecriture\ComplementDirigeants;
use App\Domaines\Dirigeants\Ecriture\EcritureDirigeants;
use App\Domaines\Dirigeants\Regles\FicheRne;
use App\Models\Company;
use App\Models\CompanyOfficer;
use App\Models\RneEntreprise;
use App\Models\TacheAvancement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Tests\Support\RnePayload;

/**
 * Complément des dirigeants par la Recherche d'entreprises (ADR-015) : seulement pour un SIREN sans
 * mandat du nouveau code (aucun, ou seulement de l'ancien code, #552), jamais en remplacement d'une
 * ligne du RNE.
 */
uses(RefreshDatabase::class);

const TACHE_ANNUAIRE = 'dirigeants:completer-annuaire';
const SIREN_ANNUAIRE_UN = '100000009';
const SIREN_ANNUAIRE_DEUX = '100000017';
const SIREN_ANNUAIRE_TROIS = '100000025';

beforeEach(function (): void {
    Date::setTestNow('2026-11-29 10:00:00');
    Sleep::fake(syncWithCarbon: true);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * @param  list<array<string, mixed>>  $dirigeants
 * @return array<string, mixed>
 */
function resultatAnnuaire(string $siren, array $dirigeants): array
{
    return ['siren' => $siren, 'nom_complet' => 'ENTREPRISE '.$siren, 'dirigeants' => $dirigeants];
}

/**
 * @return array<string, mixed>
 */
function dirigeantAnnuaire(string $nom, string $prenoms, string $qualite, ?string $naissance = '1965-04'): array
{
    return [
        'nom' => $nom,
        'prenoms' => $prenoms,
        'qualite' => $qualite,
        'date_de_naissance' => $naissance,
        'type_dirigeant' => 'personne physique',
    ];
}

/**
 * La Recherche d'entreprises rend, pour chaque SIREN demandé, ses résultats ; un SIREN sans entrée n'a aucun résultat.
 *
 * @param  array<string, list<array<string, mixed>>|MockResponse>  $parSiren
 */
function annuaireRepond(array $parSiren): void
{
    MockClient::destroyGlobal();
    MockClient::global([
        ChercherEntreprises::class => function (PendingRequest $envoi) use ($parSiren): MockResponse {
            $reponse = $parSiren[$envoi->query()->get('q')] ?? [];

            return $reponse instanceof MockResponse ? $reponse : MockResponse::make(['results' => $reponse]);
        },
    ]);
}

/**
 * @return list<string> le SIREN de chaque recherche envoyée, dans l'ordre
 */
function sirenCherches(): array
{
    return array_map(
        fn ($reponse): string => (string) $reponse->getPendingRequest()->query()->get('q'),
        MockClient::getGlobal()->getRecordedResponses(),
    );
}

function entrepriseSansDirigeant(string $siren, bool $cible = false): Company
{
    return Company::factory()->create(['siren' => $siren, 'is_target' => $cible]);
}

test('les dirigeants de la Recherche d\'entreprises sont écrits sans date d\'effet, avec leur fonction de la table', function (): void {
    $entreprise = entrepriseSansDirigeant(SIREN_ANNUAIRE_UN);
    annuaireRepond([SIREN_ANNUAIRE_UN => [resultatAnnuaire(SIREN_ANNUAIRE_UN, [
        dirigeantAnnuaire('Dupont', 'Jean', 'Gérant'),
        dirigeantAnnuaire('Martin', 'Luc', 'Président de SAS', '1970-02'),
        dirigeantAnnuaire('Durand', 'Eve', 'Fonction inventée', null),
    ])]]);

    expect(Artisan::call(TACHE_ANNUAIRE))->toBe(0);

    $mandats = CompanyOfficer::query()->where('siren', SIREN_ANNUAIRE_UN)->orderBy('id')->get();

    expect($mandats)->toHaveCount(3)
        ->and($mandats->pluck('role_code')->all())->toBe(['30', '73', null])
        ->and($mandats->pluck('role')->all())->toBe(['Gérant', 'Président de SAS', 'Fonction inventée'])
        ->and($mandats->pluck('role_type')->all())->toBe(['executive', 'executive', 'board'])
        ->and($mandats[0]->name)->toBe('Jean Dupont')
        ->and($mandats[0]->birth_date->toDateString())->toBe('1965-04-01')
        ->and($mandats[2]->birth_date)->toBeNull()
        ->and($mandats->pluck('appointment_date')->filter()->all())->toBe([])
        ->and($mandats->pluck('dirigeants_source')->unique()->all())->toBe(['recherche_entreprises'])
        ->and($mandats->pluck('source')->unique()->all())->toBe(['recherche_entreprises'])
        ->and($mandats->pluck('company_id')->unique()->all())->toBe([$entreprise->id])
        ->and($mandats[0]->dirigeants_maj_le->toDateTimeString())->toBe('2026-11-29 10:00:00')
        ->and(Artisan::all()[TACHE_ANNUAIRE]->bilan()->traites)->toBe(1);
});

test('une personne morale dirigeante est un mandat pm', function (): void {
    entrepriseSansDirigeant(SIREN_ANNUAIRE_UN);
    annuaireRepond([SIREN_ANNUAIRE_UN => [resultatAnnuaire(SIREN_ANNUAIRE_UN, [[
        'siren' => '732829320',
        'denomination' => 'HOLDING DUPONT',
        'qualite' => 'Administrateur',
        'type_dirigeant' => 'personne morale',
    ]])]]);

    Artisan::call(TACHE_ANNUAIRE);

    $mandat = CompanyOfficer::query()->sole();

    expect($mandat->type)->toBe('pm')
        ->and($mandat->name)->toBe('HOLDING DUPONT')
        ->and($mandat->role_code)->toBe('65')
        ->and($mandat->birth_date)->toBeNull();
});

test('le résultat d\'un autre SIREN n\'est pas pris : l\'essai est daté, sans échec', function (): void {
    entrepriseSansDirigeant(SIREN_ANNUAIRE_UN);
    annuaireRepond([SIREN_ANNUAIRE_UN => [resultatAnnuaire(SIREN_ANNUAIRE_DEUX, [dirigeantAnnuaire('Dupont', 'Jean', 'Gérant')])]]);

    expect(Artisan::call(TACHE_ANNUAIRE))->toBe(0)
        ->and(CompanyOfficer::query()->count())->toBe(0)
        ->and(RneEntreprise::query()->where('siren', SIREN_ANNUAIRE_UN)->sole()->annuaire_essai_le->toDateTimeString())->toBe('2026-11-29 10:00:00');
});

test('une entreprise que la Recherche d\'entreprises ne rend pas, ou sans dirigeant, est datée, sans échec', function (array $resultats): void {
    entrepriseSansDirigeant(SIREN_ANNUAIRE_UN);
    annuaireRepond([SIREN_ANNUAIRE_UN => $resultats]);

    expect(Artisan::call(TACHE_ANNUAIRE))->toBe(0)
        ->and(CompanyOfficer::query()->count())->toBe(0)
        ->and(RneEntreprise::query()->where('siren', SIREN_ANNUAIRE_UN)->sole()->annuaire_essai_le)->not->toBeNull();
})->with([
    'aucun résultat' => [[]],
    'dirigeants vides' => [[resultatAnnuaire(SIREN_ANNUAIRE_UN, [])]],
    'dirigeants sans nom' => [[resultatAnnuaire(SIREN_ANNUAIRE_UN, [['nom' => '', 'prenoms' => 'Jean', 'qualite' => 'Gérant']])]],
]);

test('un essai sans résultat n\'est réessayé qu\'après 30 jours', function (): void {
    entrepriseSansDirigeant(SIREN_ANNUAIRE_UN);
    annuaireRepond([]);

    Artisan::call(TACHE_ANNUAIRE);
    Date::setTestNow('2026-12-27 10:00:00');
    Artisan::call(TACHE_ANNUAIRE);

    expect(sirenCherches())->toBe([SIREN_ANNUAIRE_UN]);

    Date::setTestNow('2026-12-29 10:01:00');
    annuaireRepond([SIREN_ANNUAIRE_UN => [resultatAnnuaire(SIREN_ANNUAIRE_UN, [dirigeantAnnuaire('Dupont', 'Jean', 'Gérant')])]]);
    Artisan::call(TACHE_ANNUAIRE);

    expect(sirenCherches())->toBe([SIREN_ANNUAIRE_UN])
        ->and(CompanyOfficer::query()->sole()->name)->toBe('Jean Dupont');
});

test('une entreprise qui a un mandat du nouveau code, même fermé, n\'est pas cherchée', function (string $source): void {
    $entreprise = entrepriseSansDirigeant(SIREN_ANNUAIRE_UN);
    CompanyOfficer::factory()->for($entreprise)->create(['source' => $source, 'dirigeants_source' => $source, 'is_active' => false]);
    annuaireRepond([SIREN_ANNUAIRE_UN => [resultatAnnuaire(SIREN_ANNUAIRE_UN, [dirigeantAnnuaire('Dupont', 'Jean', 'Gérant')])]]);

    Artisan::call(TACHE_ANNUAIRE);

    expect(sirenCherches())->toBe([]);
})->with(['rne', 'recherche_entreprises']);

test('une entreprise qui n\'a que des mandats de l\'ancien code est cherchée, et ses mandats anciens restent jusqu\'à la reprise', function (string $source): void {
    $entreprise = entrepriseSansDirigeant(SIREN_ANNUAIRE_UN, cible: true);
    CompanyOfficer::factory()->for($entreprise)->create(['name' => 'Ancien', 'source' => $source, 'is_active' => true, 'removal_date' => null]);
    annuaireRepond([SIREN_ANNUAIRE_UN => [resultatAnnuaire(SIREN_ANNUAIRE_UN, [dirigeantAnnuaire('Dupont', 'Jean', 'Gérant')])]]);

    expect(Artisan::call(TACHE_ANNUAIRE))->toBe(0)
        ->and(sirenCherches())->toBe([SIREN_ANNUAIRE_UN])
        ->and(CompanyOfficer::query()->where('siren', SIREN_ANNUAIRE_UN)->orderBy('id')->pluck('dirigeants_source', 'name')->all())
        ->toBe(['Ancien' => null, 'Jean Dupont' => 'recherche_entreprises']);
})->with(['annuaire', 'inpi', 'inpi_formalites', 'pappers']);

test('les cibles se cherchent avant les autres entreprises, la limite se partage et la position dit la phase', function (): void {
    entrepriseSansDirigeant(SIREN_ANNUAIRE_UN);
    $cible = entrepriseSansDirigeant(SIREN_ANNUAIRE_DEUX, cible: true);
    annuaireRepond([]);

    Artisan::call(TACHE_ANNUAIRE, ['--limite' => 1]);

    expect(sirenCherches())->toBe([SIREN_ANNUAIRE_DEUX])
        ->and(TacheAvancement::query()->where('tache', TACHE_ANNUAIRE)->value('position'))->toBe("cibles:{$cible->id}");

    Artisan::call(TACHE_ANNUAIRE, ['--limite' => 5]);

    // La cible, datée, attend ses 30 jours : seule l'autre entreprise se cherche à son tour.
    expect(sirenCherches())->toBe([SIREN_ANNUAIRE_DEUX, SIREN_ANNUAIRE_UN]);
});

test('un SIREN mal formé est compté à part, sans échec', function (): void {
    Company::factory()->create(['siren' => '123456789']);
    annuaireRepond([]);

    expect(Artisan::call(TACHE_ANNUAIRE))->toBe(0)
        ->and(Artisan::output())->toContain('SIREN mal formés : 1')
        ->and(sirenCherches())->toBe([]);
});

test('trois pannes de suite arrêtent le passage, un refus propre à l\'entreprise non', function (): void {
    foreach ([SIREN_ANNUAIRE_UN, SIREN_ANNUAIRE_DEUX, SIREN_ANNUAIRE_TROIS, '100000033'] as $siren) {
        entrepriseSansDirigeant($siren);
    }

    annuaireRepond(array_fill_keys([SIREN_ANNUAIRE_UN, SIREN_ANNUAIRE_DEUX, SIREN_ANNUAIRE_TROIS, '100000033'], MockResponse::make([], 503)));

    expect(Artisan::call(TACHE_ANNUAIRE))->toBe(1)
        ->and(Artisan::all()[TACHE_ANNUAIRE]->bilan()->echecs)->toBe(3)
        ->and(Artisan::output())->toContain('Arrêt après 3 échecs de suite');

    annuaireRepond(array_fill_keys([SIREN_ANNUAIRE_UN, SIREN_ANNUAIRE_DEUX, SIREN_ANNUAIRE_TROIS, '100000033'], MockResponse::make([], 400)));

    expect(Artisan::call(TACHE_ANNUAIRE))->toBe(1)
        ->and(Artisan::all()[TACHE_ANNUAIRE]->bilan()->echecs)->toBe(4);
});

test('le complément ne touche jamais un SIREN qui a un mandat rne : aucun appel', function (): void {
    EcritureDirigeants::ecrire(SIREN_ANNUAIRE_UN, FicheRne::depuis(RnePayload::fiche([RnePayload::pouvoir('Dupont', ['Jean'], '30')])), Date::now());
    annuaireRepond([SIREN_ANNUAIRE_UN => [resultatAnnuaire(SIREN_ANNUAIRE_UN, [dirigeantAnnuaire('Martin', 'Luc', 'Gérant')])]]);

    expect(app(ComplementDirigeants::class)->completer(SIREN_ANNUAIRE_UN, Date::now()))->toBe(0)
        ->and(CompanyOfficer::query()->pluck('name')->all())->toBe(['Jean Dupont'])
        ->and(sirenCherches())->toBe([]);
});

test('un dirigeant qui n\'est plus rendu est fermé, jamais supprimé', function (): void {
    annuaireRepond([SIREN_ANNUAIRE_UN => [resultatAnnuaire(SIREN_ANNUAIRE_UN, [
        dirigeantAnnuaire('Dupont', 'Jean', 'Gérant'),
        dirigeantAnnuaire('Martin', 'Luc', 'Directeur Général'),
    ])]]);
    app(ComplementDirigeants::class)->completer(SIREN_ANNUAIRE_UN, Date::now());

    annuaireRepond([SIREN_ANNUAIRE_UN => [resultatAnnuaire(SIREN_ANNUAIRE_UN, [dirigeantAnnuaire('Dupont', 'Jean', 'Gérant')])]]);
    app(ComplementDirigeants::class)->completer(SIREN_ANNUAIRE_UN, Date::now()->addDay());

    $mandats = CompanyOfficer::query()->orderBy('id')->get();

    expect($mandats)->toHaveCount(2)
        ->and($mandats[0]->is_active)->toBeTrue()
        ->and($mandats[1]->is_active)->toBeFalse()
        ->and($mandats[1]->removal_date->toDateString())->toBe('2026-11-30');
});
