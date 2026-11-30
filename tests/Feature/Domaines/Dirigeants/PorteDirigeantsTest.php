<?php

use App\Domaines\Commun\AppelsExternes\Annuaire\ChercherEntreprises;
use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Rne\LireEntreprise;
use App\Domaines\Commun\AppelsExternes\Rne\SeConnecter;
use App\Domaines\Dirigeants\Portes\DirigeantsDuSiren;
use App\Models\BodaccScan;
use App\Models\Company;
use App\Models\CompanyOfficer;
use App\Models\RneEntreprise;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Support\RnePayload;

/**
 * Porte vers les dirigeants d'un SIREN, pour le bouton « Dirigeants » (ADR-015) : le RNE, puis la
 * Recherche d'entreprises s'il ne rend aucun mandat, puis le registre.
 */
uses(RefreshDatabase::class);

const SIREN_PORTE = '552100554';

beforeEach(function (): void {
    Date::setTestNow('2026-11-29 10:00:00');
    Sleep::fake(syncWithCarbon: true);
    config(['services.inpi.username' => 'identifiant-de-test', 'services.inpi.password' => 'mot-de-passe-de-test']);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * @param  list<array<string, mixed>>  $resultatsAnnuaire
 */
function porteRepond(MockResponse $fiche, array|MockResponse $resultatsAnnuaire = []): void
{
    MockClient::destroyGlobal();
    MockClient::global([
        SeConnecter::class => MockResponse::make(['token' => 'jeton-de-test']),
        LireEntreprise::class => $fiche,
        ChercherEntreprises::class => $resultatsAnnuaire instanceof MockResponse ? $resultatsAnnuaire : MockResponse::make(['results' => $resultatsAnnuaire]),
    ]);
}

/**
 * @return list<class-string> les requêtes envoyées, dans l'ordre
 */
function requetesDeLaPorte(): array
{
    return array_map(
        fn ($reponse): string => $reponse->getRequest()::class,
        MockClient::getGlobal()->getRecordedResponses(),
    );
}

function dirigeantsDuSiren(string $siren = SIREN_PORTE): ?Illuminate\Database\Eloquent\Collection
{
    return app(DirigeantsDuSiren::class)->rafraichir($siren);
}

test('le RNE donne les mandats actifs, le capital et le dirigeant du registre, sans appeler la Recherche d\'entreprises', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_PORTE]);
    $ligne = BodaccScan::factory()->create(['siren' => SIREN_PORTE, 'nom_dirigeant' => null, 'fonction_dirigeant' => null, 'inpi_enriched_at' => null]);
    porteRepond(MockResponse::make(RnePayload::fiche([
        RnePayload::pouvoir('Dupont', ['Jean'], '73', '1965-04', ['dateEffet' => '2018-03-12']),
        RnePayload::pouvoir('Martin', ['Luc'], '65', '1970-02'),
    ], ['montantCapital' => 25000])));

    $mandats = dirigeantsDuSiren();

    expect($mandats->pluck('name')->all())->toBe(['Jean Dupont', 'Luc Martin'])
        ->and($mandats->pluck('dirigeants_source')->unique()->all())->toBe(['rne'])
        ->and(RneEntreprise::query()->sole()->capital)->toBe(25000)
        ->and($entreprise->refresh()->capital)->toBe(25000)
        ->and($ligne->refresh()->nom_dirigeant)->toBe('Jean Dupont')
        ->and($ligne->fonction_dirigeant)->toBe('Président de SAS')
        ->and(requetesDeLaPorte())->not->toContain(ChercherEntreprises::class);
});

test('un mandat du complément est fermé par ceux du RNE, seuls les mandats actifs sont rendus', function (): void {
    CompanyOfficer::factory()->create(['siren' => SIREN_PORTE, 'name' => 'Ancien Complément', 'source' => 'recherche_entreprises', 'dirigeants_source' => 'recherche_entreprises', 'is_active' => true]);
    porteRepond(MockResponse::make(RnePayload::fiche([RnePayload::pouvoir('Dupont', ['Jean'], '30')])));

    $mandats = dirigeantsDuSiren();

    expect($mandats->pluck('name')->all())->toBe(['Jean Dupont'])
        ->and(CompanyOfficer::query()->count())->toBe(2);
});

test('un SIREN que le RNE ignore se complète par la Recherche d\'entreprises, et l\'essai du RNE est daté', function (): void {
    porteRepond(MockResponse::make([], 404), [[
        'siren' => SIREN_PORTE,
        'dirigeants' => [['nom' => 'Dupont', 'prenoms' => 'Jean', 'qualite' => 'Gérant', 'date_de_naissance' => '1965-04', 'type_dirigeant' => 'personne physique']],
    ]]);

    $mandats = dirigeantsDuSiren();

    expect($mandats->pluck('name')->all())->toBe(['Jean Dupont'])
        ->and($mandats[0]->dirigeants_source)->toBe('recherche_entreprises')
        ->and($mandats[0]->role_code)->toBe('30')
        ->and(RneEntreprise::query()->sole()->rne_introuvable_le->toDateTimeString())->toBe('2026-11-29 10:00:00');
});

test('une fiche du RNE sans mandat se complète aussi par la Recherche d\'entreprises', function (): void {
    porteRepond(MockResponse::make(RnePayload::fiche([])), [[
        'siren' => SIREN_PORTE,
        'dirigeants' => [['nom' => 'Dupont', 'prenoms' => 'Jean', 'qualite' => 'Président de SAS', 'type_dirigeant' => 'personne physique']],
    ]]);

    $mandats = dirigeantsDuSiren();

    expect($mandats->pluck('role')->all())->toBe(['Président de SAS'])
        ->and(requetesDeLaPorte())->toContain(ChercherEntreprises::class);
});

test('un SIREN inconnu du RNE et de la Recherche d\'entreprises rend null', function (): void {
    porteRepond(MockResponse::make([], 404), []);

    expect(dirigeantsDuSiren())->toBeNull()
        ->and(CompanyOfficer::query()->count())->toBe(0);
});

test('un SIREN connu du RNE sans mandat, inconnu de la Recherche d\'entreprises, rend une liste vide', function (): void {
    porteRepond(MockResponse::make(RnePayload::fiche([])), []);

    $mandats = dirigeantsDuSiren();

    expect($mandats)->not->toBeNull()
        ->and($mandats)->toHaveCount(0);
});

test('un SIREN mal formé rend null, sans aucun appel', function (): void {
    porteRepond(MockResponse::make(RnePayload::fiche()));

    expect(dirigeantsDuSiren('123456789'))->toBeNull()
        ->and(requetesDeLaPorte())->toBe([]);
});

test('un SIREN absent de companies s\'écrit sans company_id, et aucune entreprise n\'est créée', function (): void {
    porteRepond(MockResponse::make(RnePayload::fiche([RnePayload::pouvoir('Dupont', ['Jean'], '30')])));

    $mandats = dirigeantsDuSiren();

    expect($mandats->pluck('company_id')->all())->toBe([null])
        ->and(RneEntreprise::query()->sole()->company_id)->toBeNull()
        ->and(Company::withTrashed()->count())->toBe(0);
});

test('le RNE en panne est un échec d\'appel, rien n\'est écrit et la Recherche d\'entreprises n\'est pas appelée', function (): void {
    porteRepond(MockResponse::make([], 503), [['siren' => SIREN_PORTE, 'dirigeants' => []]]);

    $erreur = null;

    try {
        dirigeantsDuSiren();
    } catch (EchecAppelExterne $attrapee) {
        $erreur = $attrapee;
    }

    expect($erreur?->estUnePanne())->toBeTrue()
        ->and(CompanyOfficer::query()->count())->toBe(0)
        ->and(RneEntreprise::query()->count())->toBe(0)
        ->and(requetesDeLaPorte())->not->toContain(ChercherEntreprises::class);
});

test('la coupure du RNE est un échec d\'appel en panne', function (): void {
    porteRepond(MockResponse::make([], 401));

    $erreur = null;

    try {
        dirigeantsDuSiren();
    } catch (EchecAppelExterne $attrapee) {
        $erreur = $attrapee;
    }

    expect($erreur?->estUnePanne())->toBeTrue()
        ->and($erreur->service)->toBe('rne');
});

test('une fiche dont formality.content est nul est un échec d\'appel, rien n\'est écrit', function (): void {
    porteRepond(MockResponse::make(['formality' => ['content' => null]]));

    expect(fn () => dirigeantsDuSiren())->toThrow(EchecAppelExterne::class, 'fiche mal formée')
        ->and(CompanyOfficer::query()->count())->toBe(0);
});

test('une fiche mal formée est un échec d\'appel, rien n\'est écrit', function (): void {
    porteRepond(MockResponse::make(['siren' => SIREN_PORTE]));

    expect(fn () => dirigeantsDuSiren())->toThrow(EchecAppelExterne::class)
        ->and(CompanyOfficer::query()->count())->toBe(0);
});

test('la Recherche d\'entreprises en panne est un échec d\'appel, après un RNE qui ignore le SIREN', function (): void {
    porteRepond(MockResponse::make([], 404), MockResponse::make([], 503));

    $erreur = null;

    try {
        dirigeantsDuSiren();
    } catch (EchecAppelExterne $attrapee) {
        $erreur = $attrapee;
    }

    expect($erreur?->estUnePanne())->toBeTrue()
        ->and($erreur->service)->toBe('annuaire');
});
