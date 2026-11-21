<?php

use App\Domaines\Commun\AppelsExternes\DataGouv\LireJeuSirene;
use App\Domaines\Commun\AppelsExternes\DataGouv\TelechargerFichier;
use App\Domaines\Identite\Regles\FormesJuridiques;
use App\Domaines\Identite\Taches\ChargerStockSirene;
use App\Models\SireneEntreprise;
use App\Models\SireneSiege;
use App\Models\SireneUniteStage;
use App\Models\TacheAvancement;
use App\Repository\SireneRepository;
use App\Services\NafService;
use App\Support\CacheKeys;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Tests\Support\DataGouvPayload;
use Tests\Support\FichierSireneEssai;

/*
 * Le chargement renomme et vide des tables (DDL), ce qui valide implicitement la transaction de
 * `RefreshDatabase` : les tables sont donc vidées au démarrage et à la fin de chaque test.
 */
uses(DatabaseTruncation::class);

const TACHE_STOCK = 'identite:charger-stock-sirene';

beforeEach(function (): void {
    $this->beforeApplicationDestroyed(fn () => $this->truncateTablesForAllConnections());

    Sleep::fake();
    Date::setTestNow('2026-11-21 03:00:00');

    $this->stockage = sys_get_temp_dir().'/cimeo-stock-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->stockage);
    $this->app->useStoragePath($this->stockage);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
    File::deleteDirectory($this->stockage);
});

/**
 * Répond au jeu SIRENE de novembre 2026 et sert les deux archives données.
 *
 * @param  string|MockResponse  $unites  octets du zip des unités légales, ou réponse à servir
 */
function stockRepondu(string|MockResponse $unites, string|MockResponse $etablissements): MockClient
{
    $servir = fn (string|MockResponse $fichier): MockResponse => $fichier instanceof MockResponse
        ? $fichier
        : MockResponse::make($fichier, 200, ['Content-Type' => 'application/zip']);

    return MockClient::global([
        LireJeuSirene::class => MockResponse::make(DataGouvPayload::jeuSirene()),
        TelechargerFichier::class => fn (PendingRequest $requete): MockResponse => $requete->getUrl() === DataGouvPayload::UNITES_LEGALES
            ? $servir($unites)
            : $servir($etablissements),
    ]);
}

/**
 * Charge le stock depuis les lignes données et rend le code de sortie de la tâche.
 *
 * @param  non-empty-list<array<string, string>>  $unites
 * @param  non-empty-list<array<string, string>>|null  $etablissements  null : un siège par unité
 */
function chargerStock(array $unites, ?array $etablissements = null): int
{
    $etablissements ??= array_map(fn (array $unite): array => FichierSireneEssai::etablissement(['siren' => $unite['siren']]), $unites);

    stockRepondu(FichierSireneEssai::zip($unites), FichierSireneEssai::zip($etablissements));

    return Artisan::call(TACHE_STOCK);
}

function ligneDuStock(string $siren): ?SireneEntreprise
{
    return SireneEntreprise::query()->where('siren', $siren)->first();
}

/** Une ligne du stock déjà en place, d'un chargement précédent. */
function stockPrecedent(): SireneEntreprise
{
    return SireneEntreprise::query()->create(['siren' => '999999999', 'raison_sociale' => 'ANCIEN STOCK', 'imported_at' => '2026-10-01 00:00:00']);
}

test('les unités actives des catégories 1, 5 et 6, diffusibles ou partiellement, sont gardées, les autres écartées', function (): void {
    expect(chargerStock([
        FichierSireneEssai::uniteLegale(['siren' => '100000001', 'categorieJuridiqueUniteLegale' => '1000', 'denominationUniteLegale' => '', 'prenomUsuelUniteLegale' => 'JEANNE', 'nomUniteLegale' => 'MARTIN']),
        FichierSireneEssai::uniteLegale(['siren' => '100000002', 'categorieJuridiqueUniteLegale' => '5499']),
        FichierSireneEssai::uniteLegale(['siren' => '100000003', 'categorieJuridiqueUniteLegale' => '6540']),
        FichierSireneEssai::uniteLegale(['siren' => '100000004', 'statutDiffusionUniteLegale' => 'P', 'denominationUniteLegale' => '[ND]', 'sigleUniteLegale' => '[ND]']),
        FichierSireneEssai::uniteLegale(['siren' => '100000005', 'categorieJuridiqueUniteLegale' => '9220']),
        FichierSireneEssai::uniteLegale(['siren' => '100000006', 'etatAdministratifUniteLegale' => 'C']),
        FichierSireneEssai::uniteLegale(['siren' => '100000007', 'statutDiffusionUniteLegale' => 'N']),
        FichierSireneEssai::uniteLegale(['siren' => '100000008', 'categorieJuridiqueUniteLegale' => '7210']),
    ]))->toBe(0);

    expect(SireneEntreprise::query()->orderBy('siren')->pluck('siren')->all())->toBe(['100000001', '100000002', '100000003', '100000004'])
        ->and(ligneDuStock('100000001')->raison_sociale)->toBe('JEANNE MARTIN')
        ->and(ligneDuStock('100000001')->forme_juridique)->toBe('Entrepreneur individuel')
        ->and(ligneDuStock('100000002')->raison_sociale)->toBe('ALPHA')
        ->and(ligneDuStock('100000004')->raison_sociale)->toBeNull()
        ->and(ligneDuStock('100000004')->sigle)->toBeNull();
});

test('une unité garde ses colonnes, son siège et la date du fichier', function (): void {
    chargerStock(
        [FichierSireneEssai::uniteLegale(['trancheEffectifsUniteLegale' => '12', 'anneeEffectifsUniteLegale' => '2023', 'sigleUniteLegale' => 'ALP'])],
        [
            FichierSireneEssai::etablissement(['etablissementSiege' => 'false', 'siret' => '12345678900020', 'codePostalEtablissement' => '69001']),
            FichierSireneEssai::etablissement(['complementAdresseEtablissement' => 'BATIMENT B', 'enseigne1Etablissement' => 'ALPHA CONSEIL']),
        ],
    );

    expect(ligneDuStock('123456789')->only([
        'raison_sociale', 'sigle', 'categorie_juridique', 'forme_juridique', 'code_naf', 'code_naf_25', 'date_creation',
        'tranche_effectif', 'effectif_approx', 'annee_effectif', 'categorie_entreprise', 'nic_siege', 'date_derniere_maj',
        'siret', 'adresse', 'code_postal', 'ville', 'code_commune', 'departement', 'enseigne', 'imported_at',
    ]))->toBe([
        'raison_sociale' => 'ALPHA',
        'sigle' => 'ALP',
        'categorie_juridique' => '5710',
        'forme_juridique' => 'SAS',
        'code_naf' => '62.01Z',
        'code_naf_25' => '62.10A',
        'date_creation' => '2010-05-01',
        'tranche_effectif' => '12',
        'effectif_approx' => 35,
        'annee_effectif' => 2023,
        'categorie_entreprise' => 'PME',
        'nic_siege' => '00012',
        'date_derniere_maj' => '2024-03-22',
        'siret' => '12345678900012',
        'adresse' => 'BATIMENT B, 12 RUE DE LA PAIX',
        'code_postal' => '75002',
        'ville' => 'PARIS',
        'code_commune' => '75102',
        'departement' => '75',
        'enseigne' => 'ALPHA CONSEIL',
        'imported_at' => '2026-11-01 00:00:00',
    ]);
});

test('une date de création hors bornes est vide', function (): void {
    chargerStock([FichierSireneEssai::uniteLegale(['dateCreationUniteLegale' => '1900-01-01'])]);

    expect(ligneDuStock('123456789')->date_creation)->toBeNull();
});

test('employeur par le caractère de l\'unité, par la tranche ou par le siège, et pas sinon', function (): void {
    chargerStock(
        [
            FichierSireneEssai::uniteLegale(['siren' => '200000001', 'caractereEmployeurUniteLegale' => 'O']),
            FichierSireneEssai::uniteLegale(['siren' => '200000002', 'trancheEffectifsUniteLegale' => '01']),
            FichierSireneEssai::uniteLegale(['siren' => '200000003']),
            FichierSireneEssai::uniteLegale(['siren' => '200000004', 'trancheEffectifsUniteLegale' => '00']),
        ],
        [
            FichierSireneEssai::etablissement(['siren' => '200000001']),
            FichierSireneEssai::etablissement(['siren' => '200000002']),
            FichierSireneEssai::etablissement(['siren' => '200000003', 'caractereEmployeurEtablissement' => 'O']),
            FichierSireneEssai::etablissement(['siren' => '200000004']),
        ],
    );

    expect(SireneEntreprise::query()->orderBy('siren')->pluck('est_employeur', 'siren')->map(fn ($valeur): bool => (bool) $valeur)->all())->toBe([
        '200000001' => true,
        '200000002' => true,
        '200000003' => true,
        '200000004' => false,
    ]);
});

test('la famille se calcule pour la nomenclature NAFRev2 seule', function (): void {
    chargerStock([
        FichierSireneEssai::uniteLegale(['siren' => '300000001']),
        FichierSireneEssai::uniteLegale(['siren' => '300000002', 'activitePrincipaleUniteLegale' => '72.2Z', 'nomenclatureActivitePrincipaleUniteLegale' => 'NAFRev1']),
        FichierSireneEssai::uniteLegale(['siren' => '300000003', 'activitePrincipaleUniteLegale' => '722Z', 'nomenclatureActivitePrincipaleUniteLegale' => 'NAP']),
    ]);

    expect(ligneDuStock('300000001')->famille)->toBe(app(NafService::class)->familleSlug('62.01Z'))->not->toBeNull()
        ->and(ligneDuStock('300000002')->famille)->toBeNull()
        ->and(ligneDuStock('300000002')->code_naf)->toBe('72.2Z')
        ->and(ligneDuStock('300000003')->famille)->toBeNull();
});

test('chaque catégorie juridique du niveau III a son libellé, 5200 et 5400 celui de leur niveau II, 5710 son abrégé', function (): void {
    $codes = array_map(fn (string $ligne): array => str_getcsv($ligne, escape: ''), array_slice(file(base_path('tests/Support/categories-juridiques.csv'), FILE_IGNORE_NEW_LINES), 1));
    $sansLibelle = array_values(array_filter(array_column($codes, 0), fn (string $code): bool => FormesJuridiques::libelle($code) === null));

    expect($codes)->toHaveCount(260)
        ->and($sansLibelle)->toBe([])
        ->and(FormesJuridiques::libelle('5770'))->toBe('Société de Participations Financières de Profession Libérale Société par actions simplifiée (SPFPL SAS)')
        ->and(FormesJuridiques::libelle('5200'))->toBe('Société en nom collectif')
        ->and(FormesJuridiques::libelle('5400'))->toBe('Société à responsabilité limitée (SARL)')
        ->and(FormesJuridiques::libelle('5710'))->toBe('SAS')
        ->and(FormesJuridiques::libelle(''))->toBeNull()
        ->and(FormesJuridiques::libelle('0'))->toBeNull();
});

test('la Corse est stockée 20, et le filtre 20 rend aussi les lignes 2A et 2B de l\'ancien stock', function (): void {
    chargerStock(
        [FichierSireneEssai::uniteLegale(['siren' => '400000001'])],
        [FichierSireneEssai::etablissement(['siren' => '400000001', 'codeCommuneEtablissement' => '2A004', 'codePostalEtablissement' => '20000'])],
    );

    SireneEntreprise::query()->create(['siren' => '400000002', 'departement' => '2A', 'date_creation' => '2011-01-01']);
    SireneEntreprise::query()->create(['siren' => '400000003', 'departement' => '2B', 'date_creation' => '2012-01-01']);
    SireneEntreprise::query()->create(['siren' => '400000004', 'departement' => '75', 'date_creation' => '2013-01-01']);

    $sirens = collect(app(SireneRepository::class)->getEntreprisesActives(['departement' => ['20']])->items())->pluck('siren')->sort()->values()->all();

    expect(ligneDuStock('400000001')->departement)->toBe('20')
        ->and($sirens)->toBe(['400000001', '400000002', '400000003']);
});

test('à la fin, les tables de transit et la jumelle sont vides, le mois noté et les mois antérieurs supprimés', function (): void {
    File::ensureDirectoryExists(storage_path('app/sirene/2026-10'));
    File::ensureDirectoryExists(storage_path('app/sirene/autre'));

    expect(chargerStock([FichierSireneEssai::uniteLegale()]))->toBe(0)
        ->and(SireneSiege::query()->count())->toBe(0)
        ->and(SireneUniteStage::query()->count())->toBe(0)
        ->and(SireneEntreprise::chargement()->count())->toBe(0)
        ->and(SireneEntreprise::query()->count())->toBe(1)
        ->and(TacheAvancement::query()->where('tache', TACHE_STOCK)->value('position'))->toBe('2026-11-01')
        ->and(File::isDirectory(storage_path('app/sirene/2026-10')))->toBeFalse()
        ->and(File::isDirectory(storage_path('app/sirene/autre')))->toBeTrue()
        ->and(File::exists(storage_path('app/sirene/2026-11/StockUniteLegale.zip')))->toBeTrue()
        ->and(Artisan::all()[TACHE_STOCK]->bilan()->traites)->toBe(2);
});

test('le stock précédent est remplacé en entier', function (): void {
    stockPrecedent();

    chargerStock([FichierSireneEssai::uniteLegale()]);

    expect(SireneEntreprise::query()->pluck('siren')->all())->toBe(['123456789']);
});

test('une erreur pendant la lecture laisse le stock précédent intact et sort en échec', function (string $unites): void {
    stockPrecedent();
    stockRepondu($unites, FichierSireneEssai::zip([FichierSireneEssai::etablissement()]));

    expect(Artisan::call(TACHE_STOCK))->toBe(1)
        ->and(SireneEntreprise::query()->pluck('raison_sociale')->all())->toBe(['ANCIEN STOCK'])
        ->and(TacheAvancement::query()->where('tache', TACHE_STOCK)->exists())->toBeFalse()
        ->and(Artisan::all()[TACHE_STOCK]->bilan()->premiereErreur)->toContain('StockUniteLegale.zip');
})->with([
    'colonne attendue absente' => fn (): string => FichierSireneEssai::zip([FichierSireneEssai::uniteLegale()], ['caractereEmployeurUniteLegale']),
    'archive illisible' => fn (): string => 'PAS UNE ARCHIVE',
    'deux CSV dans l\'archive' => fn (): string => FichierSireneEssai::zip([FichierSireneEssai::uniteLegale()], [], ['Stock.csv', 'Autre.csv']),
    'en-tête absent' => fn (): string => FichierSireneEssai::zipBrut(''),
    'ligne de largeur fausse après un lot écrit' => fn (): string => FichierSireneEssai::zipBrut(FichierSireneEssai::csv(array_map(
        fn (int $rang): array => FichierSireneEssai::uniteLegale(['siren' => sprintf('5%08d', $rang)]),
        range(1, 1001),
    ))."500000000,A\n"),
]);

test('un fichier sans unité gardée ne remplace pas le stock', function (): void {
    stockPrecedent();

    expect(chargerStock([FichierSireneEssai::uniteLegale(['categorieJuridiqueUniteLegale' => '9220'])]))->toBe(1)
        ->and(SireneEntreprise::query()->pluck('raison_sociale')->all())->toBe(['ANCIEN STOCK'])
        ->and(Artisan::all()[TACHE_STOCK]->bilan()->premiereErreur)->toContain('jumelle vide');
});

test('des fichiers de mois différents sont refusés', function (): void {
    stockPrecedent();
    $ressources = DataGouvPayload::ressources();
    $ressources[2]['title'] = 'Sirene : Fichier StockEtablissement - 01 octobre 2026';
    $client = MockClient::global([LireJeuSirene::class => MockResponse::make(DataGouvPayload::jeuSirene($ressources))]);

    expect(Artisan::call(TACHE_STOCK))->toBe(1)
        ->and(Artisan::all()[TACHE_STOCK]->bilan()->premiereErreur)->toContain('mois différents')
        ->and(SireneEntreprise::query()->pluck('raison_sociale')->all())->toBe(['ANCIEN STOCK']);
    $client->assertNotSent(TelechargerFichier::class);
});

test('un échange coupé entre deux renommages est fini au passage suivant', function (bool $apresLeDeuxieme): void {
    stockPrecedent();
    SireneEntreprise::chargement()->insert(['siren' => '123456789', 'raison_sociale' => 'NOUVEAU STOCK']);
    Schema::rename('sirene_entreprises', 'sirene_entreprises_ancien');

    if ($apresLeDeuxieme) {
        Schema::rename(SireneEntreprise::TABLE_CHARGEMENT, 'sirene_entreprises');
    }

    TacheAvancement::query()->create(['tache' => TACHE_STOCK, 'position' => '2026-11-01']);
    stockRepondu(FichierSireneEssai::zip([FichierSireneEssai::uniteLegale()]), FichierSireneEssai::zip([FichierSireneEssai::etablissement()]));

    expect(Artisan::call(TACHE_STOCK))->toBe(0)
        ->and(Schema::hasTable('sirene_entreprises_ancien'))->toBeFalse()
        ->and(SireneEntreprise::query()->pluck('raison_sociale')->all())->toBe(['NOUVEAU STOCK'])
        ->and(SireneEntreprise::chargement()->pluck('raison_sociale')->all())->toBe(['ANCIEN STOCK']);
})->with([
    'après le premier' => [false],
    'après le deuxième' => [true],
]);

test('un téléchargement refusé sort en échec, sans toucher au stock', function (): void {
    stockPrecedent();
    stockRepondu(MockResponse::make('', 404), FichierSireneEssai::zip([FichierSireneEssai::etablissement()]));

    expect(Artisan::call(TACHE_STOCK))->toBe(1)
        ->and(SireneEntreprise::query()->pluck('raison_sociale')->all())->toBe(['ANCIEN STOCK']);
});

test('un mois déjà chargé n\'est ni téléchargé ni relu', function (): void {
    stockPrecedent();
    TacheAvancement::query()->create(['tache' => TACHE_STOCK, 'position' => '2026-11-01']);
    $client = stockRepondu(FichierSireneEssai::zip([FichierSireneEssai::uniteLegale()]), FichierSireneEssai::zip([FichierSireneEssai::etablissement()]));

    expect(Artisan::call(TACHE_STOCK))->toBe(0)
        ->and(SireneEntreprise::query()->pluck('raison_sociale')->all())->toBe(['ANCIEN STOCK']);
    $client->assertNotSent(TelechargerFichier::class);
});

test('un chargement change la génération des caches du stock et oublie ses clés fixes', function (): void {
    foreach (CacheKeys::STOCK_SIRENE as $cle) {
        Cache::put($cle, 'avant', 3600);
    }

    $compteAvant = CacheKeys::carteActivesCount(['famille' => ['logiciel_it']]);

    chargerStock([FichierSireneEssai::uniteLegale()]);

    expect(CacheKeys::generationStock())->toBe(2)
        ->and(CacheKeys::carteActivesCount(['famille' => ['logiciel_it']]))->not->toBe($compteAvant)
        ->and(array_filter(CacheKeys::STOCK_SIRENE, fn (string $cle): bool => Cache::has($cle)))->toBe([]);
});

test('un verrou tenu fait échouer la tâche sans rien toucher', function (): void {
    stockPrecedent();
    $client = stockRepondu(FichierSireneEssai::zip([FichierSireneEssai::uniteLegale()]), FichierSireneEssai::zip([FichierSireneEssai::etablissement()]));
    $verrou = Cache::lock(TACHE_STOCK, 60);
    $verrou->get();

    try {
        expect(Artisan::call(TACHE_STOCK))->toBe(1)
            ->and(Artisan::all()[TACHE_STOCK]->bilan()->premiereErreur)->toBe('chargement déjà en cours')
            ->and(SireneEntreprise::query()->pluck('raison_sociale')->all())->toBe(['ANCIEN STOCK']);
        $client->assertNothingSent();
    } finally {
        $verrou->release();
    }
});

test('la jumelle a les colonnes et les index du stock, noms compris', function (): void {
    $forme = fn (string $table): array => [
        'colonnes' => collect(Schema::getColumns($table))->map(fn (array $colonne): array => collect($colonne)->only(['name', 'type', 'nullable', 'default', 'auto_increment'])->all())->all(),
        'index' => collect(Schema::getIndexes($table))->map(fn (array $index): array => collect($index)->only(['name', 'columns', 'unique', 'primary'])->all())->sortBy('name')->values()->all(),
    ];

    expect($forme(SireneEntreprise::TABLE_CHARGEMENT))->toBe($forme('sirene_entreprises'));
});

test('la tâche est de la chaîne identite, sans dépendance', function (): void {
    $tache = app(ChargerStockSirene::class);

    expect($tache->chaine())->toBe('identite')
        ->and($tache->apres())->toBe([]);
});
