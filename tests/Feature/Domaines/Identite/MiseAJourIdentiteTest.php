<?php

use App\Domaines\Commun\AppelsExternes\DataGouv\LireJeuSirene;
use App\Domaines\Commun\AppelsExternes\DataGouv\TelechargerFichier;
use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Identite\Taches\CompleterRegistre;
use App\Models\BodaccScan;
use App\Models\Company;
use App\Models\SireneEntreprise;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Tests\Support\DataGouvPayload;
use Tests\Support\FichierSireneEssai;

/*
 * Le chargement du fichier renomme et vide des tables (DDL), ce qui valide implicitement la
 * transaction de `RefreshDatabase` : les tables sont vidées au démarrage et à la fin de chaque test.
 */
uses(DatabaseTruncation::class);

beforeEach(function (): void {
    $this->beforeApplicationDestroyed(fn () => $this->truncateTablesForAllConnections());

    Sleep::fake();
    Date::setTestNow('2026-11-21 03:00:00');

    $this->stockage = sys_get_temp_dir().'/cimeo-identite-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->stockage);
    $this->app->useStoragePath($this->stockage);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
    File::deleteDirectory($this->stockage);
});

/** Date du fichier de novembre 2026 que sert `DataGouvPayload`. */
const MOIS_DU_FICHIER = '2026-11-01 00:00:00';

/**
 * Charge le fichier des lignes données ; un siège par unité, sauf celles de `$sansSiege`.
 *
 * @param  non-empty-list<array<string, string>>  $unites
 * @param  list<string>  $sansSiege
 * @param  list<string>  $colonnesRetirees  colonnes absentes du fichier des unités
 */
function chargerLeFichier(array $unites, array $sansSiege = [], array $colonnesRetirees = []): int
{
    $sieges = array_map(
        fn (array $unite): array => FichierSireneEssai::etablissement(['siren' => $unite['siren']]),
        array_values(array_filter($unites, fn (array $unite): bool => ! in_array($unite['siren'], $sansSiege, true))),
    );
    $sieges = $sieges === [] ? [FichierSireneEssai::etablissement(['siren' => '999999999'])] : $sieges;

    MockClient::global([
        LireJeuSirene::class => MockResponse::make(DataGouvPayload::jeuSirene()),
        TelechargerFichier::class => fn (PendingRequest $requete): MockResponse => MockResponse::make(
            $requete->getUrl() === DataGouvPayload::UNITES_LEGALES ? FichierSireneEssai::zip($unites, $colonnesRetirees) : FichierSireneEssai::zip($sieges),
            200,
            ['Content-Type' => 'application/zip'],
        ),
    ]);

    return Artisan::call('identite:charger-stock-sirene');
}

/**
 * @param  array<string, mixed>  $colonnes
 */
function entrepriseConnue(string $siren, array $colonnes = []): Company
{
    return Company::factory()->create($colonnes + [
        'siren' => $siren,
        'name' => 'ANCIEN NOM',
        'activity' => 'NAFRev2',
        'address' => '1 RUE ANCIENNE',
        'postal_code' => '69001',
        'city' => 'LYON',
        'status' => 'active',
        'identite_source' => 'sirene',
        'identite_maj_le' => '2026-10-01 00:00:00',
    ]);
}

function identiteDe(string $siren): Company
{
    return Company::withTrashed()->where('siren', $siren)->sole();
}

test('l\'identité d\'une entreprise connue est réécrite, datée du mois du fichier, adresse du siège comprise et activité vidée', function (): void {
    entrepriseConnue('123456789');

    expect(chargerLeFichier([FichierSireneEssai::uniteLegale()]))->toBe(0);

    $entreprise = identiteDe('123456789');

    expect($entreprise->only(['name', 'legal_form', 'naf_code', 'naf_nomenclature', 'status', 'diffusion', 'address', 'postal_code', 'city', 'code_commune', 'departement', 'activity', 'identite_source']))->toBe([
        'name' => 'ALPHA',
        'legal_form' => '5710',
        'naf_code' => '62.01Z',
        'naf_nomenclature' => 'NAFRev2',
        'status' => 'active',
        'diffusion' => 'O',
        'address' => '12 RUE DE LA PAIX',
        'postal_code' => '75002',
        'city' => 'PARIS',
        'code_commune' => '75102',
        'departement' => '75',
        'activity' => null,
        'identite_source' => 'sirene',
    ])
        ->and($entreprise->creation_date->toDateString())->toBe('2010-05-01')
        ->and($entreprise->fermee_le)->toBeNull()
        ->and($entreprise->identite_maj_le->toDateTimeString())->toBe(MOIS_DU_FICHIER);
});

test('une entreprise retirée est mise à jour et reste retirée', function (): void {
    entrepriseConnue('123456789')->delete();

    chargerLeFichier([FichierSireneEssai::uniteLegale()]);

    expect(identiteDe('123456789')->trashed())->toBeTrue()
        ->and(identiteDe('123456789')->name)->toBe('ALPHA');
});

test('une entreprise fermée ou hors du périmètre du stock reçoit quand même son identité', function (): void {
    entrepriseConnue('200000001');
    entrepriseConnue('200000002');

    chargerLeFichier([
        FichierSireneEssai::uniteLegale(['siren' => '200000001', 'etatAdministratifUniteLegale' => 'C', 'dateDebut' => '2025-06-30']),
        FichierSireneEssai::uniteLegale(['siren' => '200000002', 'categorieJuridiqueUniteLegale' => '9220', 'denominationUniteLegale' => 'ASSOCIATION BETA']),
        FichierSireneEssai::uniteLegale(['siren' => '200000003']),
    ]);

    expect(identiteDe('200000001')->status)->toBe('closed')
        ->and(identiteDe('200000001')->fermee_le->toDateString())->toBe('2025-06-30')
        ->and(identiteDe('200000002')->name)->toBe('ASSOCIATION BETA')
        ->and(identiteDe('200000002')->legal_form)->toBe('9220')
        ->and(SireneEntreprise::query()->pluck('siren')->all())->toBe(['200000003']);
});

test('sans siège dans le fichier, l\'entreprise garde son adresse', function (): void {
    entrepriseConnue('123456789');

    chargerLeFichier([FichierSireneEssai::uniteLegale()], sansSiege: ['123456789']);

    expect(identiteDe('123456789')->only(['name', 'address', 'postal_code', 'city']))->toBe([
        'name' => 'ALPHA',
        'address' => '1 RUE ANCIENNE',
        'postal_code' => '69001',
        'city' => 'LYON',
    ]);
});

test('un SIREN en attente trouvé dans le fichier devient une entreprise, source bodacc ; un SIREN inconnu n\'en devient pas une', function (): void {
    Rattachement::entreprise('100000009', 'procedures');

    chargerLeFichier([FichierSireneEssai::uniteLegale(['siren' => '100000009']), FichierSireneEssai::uniteLegale(['siren' => '111111118'])]);

    $creee = identiteDe('100000009');

    expect($creee->source)->toBe('bodacc')
        ->and($creee->name)->toBe('ALPHA')
        ->and($creee->identite_maj_le->toDateTimeString())->toBe(MOIS_DU_FICHIER)
        ->and(Company::withTrashed()->pluck('siren')->all())->toBe(['100000009']);
});

test('une entreprise créée entre-temps pour un SIREN en attente est mise à jour, sans échec', function (): void {
    Rattachement::entreprise('100000009', 'procedures');
    // Créée par une autre requête après la lecture des entreprises du lot, hors de la création
    // du chargement : son point de sauvegarde, annulé sur le doublon, ne l'efface pas.
    $creee = false;
    DB::listen(function (QueryExecuted $requete) use (&$creee): void {
        if (! $creee && str_contains($requete->sql, 'rattachements_en_attente')) {
            $creee = true;
            Company::query()->insert(['siren' => '100000009', 'name' => 'CRÉÉE PAR L\'API', 'source' => 'manual', 'created_at' => Date::now(), 'updated_at' => Date::now()]);
        }
    });

    expect(chargerLeFichier([FichierSireneEssai::uniteLegale(['siren' => '100000009'])]))->toBe(0)
        ->and(Company::withTrashed()->count())->toBe(1)
        ->and(identiteDe('100000009')->only(['name', 'source']))->toBe(['name' => 'ALPHA', 'source' => 'manual']);
});

test('un fichier des unités sans date de début de période est refusé, rien n\'est écrit', function (): void {
    entrepriseConnue('123456789');

    expect(chargerLeFichier([FichierSireneEssai::uniteLegale()], colonnesRetirees: ['dateDebut']))->toBe(1)
        ->and(Artisan::all()['identite:charger-stock-sirene']->bilan()->premiereErreur)->toContain('dateDebut')
        ->and(identiteDe('123456789')->name)->toBe('ANCIEN NOM');
});

test('une entreprise absente du fichier n\'est pas touchée et est comptée à part', function (): void {
    entrepriseConnue('300000001');
    entrepriseConnue('123456789');

    chargerLeFichier([FichierSireneEssai::uniteLegale()]);

    expect(identiteDe('300000001')->identite_maj_le->toDateTimeString())->toBe('2026-10-01 00:00:00')
        ->and(identiteDe('300000001')->name)->toBe('ANCIEN NOM')
        ->and(identiteDe('300000001')->activity)->toBe('NAFRev2')
        ->and(Artisan::output())->toContain('entreprises mises à jour : 1, créées : 0, SIREN du registre : 0, entreprises absentes du fichier : 1')
        ->and(Artisan::all()['identite:charger-stock-sirene']->bilan()->traites)->toBe(3);
});

test('chaque ligne du registre d\'un SIREN du fichier reçoit NAF, tranche, forme, date de création et date, sans toucher raison sociale ni SIRENE brut', function (): void {
    $annonces = BodaccScan::factory()->count(2)->create([
        'siren' => '123456789',
        'raison_sociale' => 'NOM DU BODACC',
        'code_naf' => null,
        'tranche_effectif' => null,
        'forme_juridique' => null,
        'date_creation_entreprise' => null,
        'sirene_raw' => ['ancien' => true],
        'enriched_at' => null,
    ]);
    $autre = BodaccScan::factory()->create(['siren' => '400000001', 'enriched_at' => null]);

    chargerLeFichier([FichierSireneEssai::uniteLegale(['trancheEffectifsUniteLegale' => '12', 'activitePrincipaleUniteLegale' => '6201Z'])]);

    foreach ($annonces as $annonce) {
        $ligne = $annonce->fresh();

        expect($ligne->only(['code_naf', 'tranche_effectif', 'forme_juridique', 'raison_sociale', 'sirene_raw']))->toBe([
            'code_naf' => '62.01Z',
            'tranche_effectif' => '12',
            'forme_juridique' => '5710',
            'raison_sociale' => 'NOM DU BODACC',
            'sirene_raw' => ['ancien' => true],
        ])
            ->and($ligne->date_creation_entreprise->toDateString())->toBe('2010-05-01')
            ->and($ligne->enriched_at->toDateTimeString())->toBe(MOIS_DU_FICHIER);
    }

    expect($autre->fresh()->enriched_at)->toBeNull()
        ->and(Artisan::output())->toContain('SIREN du registre : 1,');
});

test('un code NAF non diffusé vide celui du registre', function (): void {
    BodaccScan::factory()->create(['siren' => '123456789', 'code_naf' => '62.01Z', 'enriched_at' => null]);

    chargerLeFichier([FichierSireneEssai::uniteLegale(['statutDiffusionUniteLegale' => 'P', 'activitePrincipaleUniteLegale' => '[ND]'])]);

    expect(BodaccScan::query()->sole()->code_naf)->toBeNull();
});

test('identite:completer-registre complète une ligne nouvelle depuis le stock et laisse celle d\'un SIREN absent du stock', function (): void {
    SireneEntreprise::query()->create([
        'siren' => '123456789',
        'code_naf' => '62.01Z',
        'tranche_effectif' => '11',
        'categorie_juridique' => '5499',
        'date_creation' => '2015-03-04',
        'imported_at' => MOIS_DU_FICHIER,
    ]);
    $nouvelle = BodaccScan::factory()->create(['siren' => '123456789', 'raison_sociale' => 'NOM DU BODACC', 'enriched_at' => null]);
    $sansStock = BodaccScan::factory()->create(['siren' => '400000001', 'enriched_at' => null]);

    expect(Artisan::call('identite:completer-registre'))->toBe(0);

    $ligne = $nouvelle->fresh();

    expect($ligne->only(['code_naf', 'tranche_effectif', 'forme_juridique', 'raison_sociale']))->toBe([
        'code_naf' => '62.01Z',
        'tranche_effectif' => '11',
        'forme_juridique' => '5499',
        'raison_sociale' => 'NOM DU BODACC',
    ])
        ->and($ligne->date_creation_entreprise->toDateString())->toBe('2015-03-04')
        ->and($ligne->enriched_at->toDateTimeString())->toBe(MOIS_DU_FICHIER)
        ->and($sansStock->fresh()->enriched_at)->toBeNull()
        ->and(Artisan::all()['identite:completer-registre']->bilan()->traites)->toBe(1);
});

test('une date de création lue au jour du chargement, et non à la date du fichier, est la même pour le stock, l\'entreprise et le registre', function (string $creation, ?string $attendue): void {
    entrepriseConnue('123456789');
    BodaccScan::factory()->create(['siren' => '123456789', 'enriched_at' => null]);

    expect(chargerLeFichier([FichierSireneEssai::uniteLegale(['dateCreationUniteLegale' => $creation])]))->toBe(0)
        ->and(identiteDe('123456789')->creation_date?->toDateString())->toBe($attendue)
        ->and(BodaccScan::query()->sole()->date_creation_entreprise?->toDateString())->toBe($attendue)
        ->and(SireneEntreprise::query()->where('siren', '123456789')->value('date_creation'))->toBe($attendue);
})->with([
    'après la date du fichier, avant le chargement' => ['2026-11-10', '2026-11-10'],
    'après le jour du chargement' => ['2026-12-01', null],
    'avant 1900-01-02' => ['1900-01-01', null],
]);

test('identite:completer-registre est de la chaîne identite, sans dépendance', function (): void {
    $tache = app(CompleterRegistre::class);

    expect($tache->chaine())->toBe('identite')
        ->and($tache->apres())->toBe([]);
});
