<?php

use App\Domaines\Commun\AppelsExternes\DataGouv\TelechargerFichier;
use App\Domaines\MarchesPublics\Ecriture\Marches;
use App\Domaines\MarchesPublics\Regles\LigneMarche;
use App\Domaines\MarchesPublics\Taches\ImporterMarches;
use App\Models\Company;
use App\Models\PublicContract;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Support\FichierSireneEssai;

/*
 * L'import renomme et vide des tables (DDL), ce qui valide implicitement la transaction de
 * `RefreshDatabase` : les tables sont donc vidées au démarrage et à la fin de chaque test.
 */
uses(DatabaseTruncation::class);

const SIREN_MARCHE = '123456789';
const AUTRE_SIREN_MARCHE = '987654321';
const SIREN_INCONNU_MARCHE = '555555555';

beforeEach(function (): void {
    $this->beforeApplicationDestroyed(fn () => $this->truncateTablesForAllConnections());

    // Les pauses avancent l'horloge : sans cela, la limite de débit de data.gouv (2 envois par minute)
    // attendrait sans fin le troisième envoi d'un téléchargement refusé.
    Sleep::fake(syncWithCarbon: true);
    Date::setTestNow('2026-12-07 06:30:00');

    $this->stockage = FichierSireneEssai::stockageTemporaire($this->app);

    Company::factory()->create(['siren' => SIREN_MARCHE]);
    Company::factory()->create(['siren' => AUTRE_SIREN_MARCHE]);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
    File::deleteDirectory($this->stockage);
});

/**
 * @param  array<string, string>  $remplace
 * @return array<string, string>
 */
function ligneDecp(array $remplace = []): array
{
    return $remplace + [
        'uid' => 'M-1',
        'titulaire_id' => SIREN_MARCHE.'00012',
        'acheteur_id' => '21750001600019',
        'montant' => '1500.50',
        'dureeMois' => '12',
        'dateNotification' => '2024-01-10',
        'objet' => 'Fourniture de papier',
        'modification_id' => '0',
    ];
}

/**
 * @param  list<array<string, string>>  $lignes
 */
function csvDecp(array $lignes, string $separateur = ','): string
{
    $flux = fopen('php://temp', 'w+');
    $entetes = array_keys($lignes[0]);
    fputcsv($flux, $entetes, $separateur, '"', '');

    foreach ($lignes as $ligne) {
        fputcsv($flux, array_map(fn (string $entete): string => $ligne[$entete], $entetes), $separateur, '"', '');
    }

    rewind($flux);

    return (string) stream_get_contents($flux);
}

function servirDecp(string $octets, string $type = 'application/gzip', int $statut = 200): void
{
    MockClient::global([TelechargerFichier::class => MockResponse::make($octets, $statut, ['Content-Type' => $type])]);
}

/**
 * Sert le fichier compressé de ces lignes et lance l'import ; rend le code de sortie.
 *
 * @param  list<array<string, string>>  $lignes
 */
function importerMarches(array $lignes): int
{
    servirDecp((string) gzencode(csvDecp($lignes)));

    return Artisan::call(ImporterMarches::NOM);
}

/** Un marché déjà en place, d'un import précédent. */
function marcheEnPlace(string $uid = 'ANCIEN', string $siren = SIREN_MARCHE): PublicContract
{
    return PublicContract::query()->create(['uid' => $uid, 'siren' => $siren, 'montant' => 10, 'modification_id' => 0]);
}

function marche(string $uid = 'M-1', string $siren = SIREN_MARCHE): ?PublicContract
{
    return PublicContract::query()->where('uid', $uid)->where('siren', $siren)->first();
}

function bilanMarches(): string
{
    return Artisan::output();
}

test('le fichier compressé est lu : une ligne par marché des entreprises connues, les autres sont hors périmètre', function (): void {
    expect(importerMarches([
        ligneDecp(),
        ligneDecp(['uid' => 'M-2', 'titulaire_id' => AUTRE_SIREN_MARCHE, 'montant' => '2000', 'dureeMois' => '6', 'dateNotification' => '2025-03-31', 'objet' => '']),
        ligneDecp(['uid' => 'M-3', 'titulaire_id' => SIREN_INCONNU_MARCHE.'00012']),
        ligneDecp(['uid' => 'M-4', 'titulaire_id' => 'inconnu']),
    ]))->toBe(0);

    expect(PublicContract::query()->count())->toBe(2)
        ->and(marche()->only(['montant', 'duree_mois', 'objet', 'acheteur_siret', 'modification_id']))->toBe([
            'montant' => '1500.50', 'duree_mois' => 12, 'objet' => 'Fourniture de papier', 'acheteur_siret' => '21750001600019', 'modification_id' => 0,
        ])
        ->and(marche()->date_notification->toDateString())->toBe('2024-01-10')
        ->and(marche()->date_fin_estimee->toDateString())->toBe('2025-01-10')
        ->and(marche('M-2', AUTRE_SIREN_MARCHE)->date_fin_estimee->toDateString())->toBe('2025-09-30')
        ->and(marche('M-2', AUTRE_SIREN_MARCHE)->objet)->toBeNull()
        ->and(bilanMarches())->toContain('lignes lues : 4, gardées : 2, hors périmètre : 2, uid écartés : 0');
});

test('un SIREN de titulaire donné seul est lu comme son SIRET', function (): void {
    importerMarches([ligneDecp(['titulaire_id' => SIREN_MARCHE])]);

    expect(marche())->not->toBeNull();
});

test('un marché absent du fichier est retiré, un marché du fichier déjà en place est remplacé', function (): void {
    marcheEnPlace('ANCIEN');
    PublicContract::query()->create(['uid' => 'M-1', 'siren' => SIREN_MARCHE, 'montant' => 99, 'objet' => 'Ancien objet']);

    expect(importerMarches([ligneDecp(), ligneDecp(['uid' => 'M-2'])]))->toBe(0)
        ->and(PublicContract::query()->orderBy('uid')->pluck('uid')->all())->toBe(['M-1', 'M-2'])
        ->and(marche()->objet)->toBe('Fourniture de papier')
        ->and(Schema::hasTable('public_contracts_ancien'))->toBeFalse()
        ->and(PublicContract::chargement()->count())->toBe(0);
});

test('les co-titulaires d\'un marché ont chacun leur ligne', function (): void {
    importerMarches([
        ligneDecp(),
        ligneDecp(['titulaire_id' => AUTRE_SIREN_MARCHE.'00033', 'montant' => '3000']),
    ]);

    expect(PublicContract::query()->where('uid', 'M-1')->orderBy('siren')->pluck('siren')->all())->toBe([SIREN_MARCHE, AUTRE_SIREN_MARCHE])
        ->and(marche('M-1', AUTRE_SIREN_MARCHE)->montant)->toBe('3000.00');
});

test('deux établissements d\'un même titulaire fondent leurs lignes en une', function (): void {
    importerMarches([ligneDecp(), ligneDecp(['titulaire_id' => SIREN_MARCHE.'00099'])]);

    expect(PublicContract::query()->count())->toBe(1);
});

test('la dernière modification donne le montant, la durée et l\'objet, la première notification donne la date', function (): void {
    importerMarches([
        ligneDecp(['dateNotification' => '']),
        ligneDecp(['modification_id' => '2', 'montant' => '300', 'dureeMois' => '24', 'objet' => 'Avenant 2', 'dateNotification' => '2024-03-01', 'acheteur_id' => '99999999900011']),
        ligneDecp(['modification_id' => '1', 'montant' => '200', 'dureeMois' => '18', 'objet' => 'Avenant 1', 'dateNotification' => '2024-02-01']),
    ]);

    expect(PublicContract::query()->count())->toBe(1)
        ->and(marche()->only(['montant', 'duree_mois', 'objet', 'acheteur_siret', 'modification_id']))->toBe([
            'montant' => '300.00', 'duree_mois' => 24, 'objet' => 'Avenant 2', 'acheteur_siret' => '99999999900011', 'modification_id' => 2,
        ])
        ->and(marche()->date_notification->toDateString())->toBe('2024-03-01')
        ->and(marche()->date_fin_estimee->toDateString())->toBe('2026-03-01');
});

test('une modification relue après des lignes d\'un autre lot rejoint le marché déjà écrit', function (): void {
    $marches = new Marches;
    $le = Date::now()->toImmutable();
    $colonnes = LigneMarche::colonnes(array_keys(ligneDecp()));
    $lire = fn (array $remplace): LigneMarche => LigneMarche::lire(ligneDecp($remplace), $colonnes, SIREN_MARCHE, $le);

    $marches->vider();
    $marches->ecrire([$lire(['dateNotification' => '2024-01-10'])]);
    $marches->ecrire([$lire(['modification_id' => '1', 'montant' => '700', 'dateNotification' => '2024-02-01'])]);

    $ecrit = PublicContract::chargement()->sole();

    expect($ecrit->montant)->toBe('700.00')
        ->and($ecrit->date_notification->toDateString())->toBe('2024-01-10')
        ->and($ecrit->modification_id)->toBe(1);
});

test('un marché qui n\'a que des modifications est gardé et compté', function (): void {
    importerMarches([
        ligneDecp(['uid' => 'M-1', 'modification_id' => '1']),
        ligneDecp(['uid' => 'M-2', 'modification_id' => '1']),
        ligneDecp(['uid' => 'M-2', 'modification_id' => '0']),
    ]);

    expect(PublicContract::query()->count())->toBe(2)
        ->and(marche()->modification_id)->toBe(1)
        ->and(bilanMarches())->toContain('modifications seules : 1');
});

test('deux casses d\'un même identifiant sont un seul marché, initial compris', function (): void {
    importerMarches([
        ligneDecp(['uid' => 'M-1', 'modification_id' => '0']),
        ligneDecp(['uid' => 'm-1', 'modification_id' => '1', 'montant' => '700']),
    ]);

    expect(PublicContract::query()->count())->toBe(1)
        ->and(PublicContract::query()->sole()->montant)->toBe('700.00')
        ->and(bilanMarches())->toContain('modifications seules : 0');
});

test('une valeur hors borne est écrite vide et comptée, la ligne est gardée', function (): void {
    importerMarches([
        ligneDecp(['uid' => 'A', 'dateNotification' => '2009-12-31']),
        ligneDecp(['uid' => 'B', 'dateNotification' => '2026-12-08']),
        ligneDecp(['uid' => 'C', 'dureeMois' => '361']),
        ligneDecp(['uid' => 'D', 'dureeMois' => '0']),
        ligneDecp(['uid' => 'E', 'montant' => '0.5']),
        ligneDecp(['uid' => 'F', 'montant' => '1000000000']),
        ligneDecp(['uid' => 'G', 'dateNotification' => '2010-01-01', 'dureeMois' => '360', 'montant' => '999999999.99']),
        ligneDecp(['uid' => 'H', 'dateNotification' => '2026-12-07', 'dureeMois' => '1', 'montant' => '1']),
        ligneDecp(['uid' => 'I', 'dateNotification' => '2024-02-30', 'dureeMois' => 'douze', 'montant' => '']),
    ]);

    expect(marche('A')->date_notification)->toBeNull()
        ->and(marche('A')->date_fin_estimee)->toBeNull()
        ->and(marche('B')->date_notification)->toBeNull()
        ->and(marche('C')->duree_mois)->toBeNull()
        ->and(marche('C')->date_fin_estimee)->toBeNull()
        ->and(marche('D')->duree_mois)->toBeNull()
        ->and(marche('E')->montant)->toBeNull()
        ->and(marche('F')->montant)->toBeNull()
        ->and(marche('G')->date_notification->toDateString())->toBe('2010-01-01')
        ->and(marche('G')->only(['duree_mois', 'montant']))->toBe(['duree_mois' => 360, 'montant' => '999999999.99'])
        ->and(marche('H')->montant)->toBe('1.00')
        ->and(marche('H')->date_fin_estimee->toDateString())->toBe('2027-01-07')
        ->and(marche('I')->only(['date_notification', 'duree_mois', 'montant']))->toBe(['date_notification' => null, 'duree_mois' => null, 'montant' => null])
        ->and(PublicContract::query()->count())->toBe(9)
        ->and(bilanMarches())->toContain('valeurs bornées : 6');
});

test('un identifiant vide ou de plus de 100 caractères écarte la ligne, 100 caractères sont gardés', function (): void {
    $limite = str_repeat('1', 100);

    importerMarches([
        ligneDecp(['uid' => $limite]),
        ligneDecp(['uid' => $limite.'2']),
        ligneDecp(['uid' => '1.7976931348623157'.str_repeat('0', 300)]),
        ligneDecp(['uid' => '  ']),
        ligneDecp(['uid' => 'M-1']),
    ]);

    expect(PublicContract::query()->orderBy('uid')->pluck('uid')->all())->toBe([$limite, 'M-1'])
        ->and(bilanMarches())->toContain('uid écartés : 3');
});

test('une ligne aux colonnes en trop ou en moins est comptée illisible, les suivantes sont lues', function (): void {
    $csv = csvDecp([ligneDecp(), ligneDecp(['uid' => 'M-2'])]);
    $lignes = explode("\n", trim($csv));
    $lignes[1] .= ',en trop';

    servirDecp((string) gzencode(implode("\n", $lignes)."\n"));

    expect(Artisan::call(ImporterMarches::NOM))->toBe(0)
        ->and(PublicContract::query()->pluck('uid')->all())->toBe(['M-2'])
        ->and(bilanMarches())->toContain('lignes illisibles : 1');
});

test('un fichier non compressé est lu tel quel', function (): void {
    servirDecp(csvDecp([ligneDecp()]), 'text/csv');

    expect(Artisan::call(ImporterMarches::NOM))->toBe(0)
        ->and(marche())->not->toBeNull();
});

test('le séparateur point-virgule, un BOM et les autres noms de colonnes sont reconnus', function (): void {
    $csv = "\xEF\xBB\xBF".csvDecp([[
        'id' => 'M-9',
        'titulaires.id' => SIREN_MARCHE.'00012',
        'acheteurId' => '21750001600019',
        'montant' => '1 500,50',
        'dureeMois' => '12',
        'datenotification' => '10/01/2024',
        'objet' => 'Fourniture',
        'modificationId' => '3',
    ]], ';');

    servirDecp((string) gzencode($csv));

    expect(Artisan::call(ImporterMarches::NOM))->toBe(0)
        ->and(marche('M-9')->only(['montant', 'modification_id']))->toBe(['montant' => '1500.50', 'modification_id' => 3])
        ->and(marche('M-9')->date_notification->toDateString())->toBe('2024-01-10');
});

test('une date de notification jour-mois-année à tirets est lue', function (): void {
    importerMarches([ligneDecp(['dateNotification' => '10-01-2024'])]);

    expect(marche()->date_notification->toDateString())->toBe('2024-01-10');
});

test('l\'identifiant explicite l\'emporte sur la colonne id', function (): void {
    expect(LigneMarche::colonnes(['id', 'uid', 'titulaire_id']))->toBe(['uid' => 'uid', 'titulaire_id' => 'titulaire_id'])
        ->and(LigneMarche::colonnes(['id', 'titulaire_id']))->toBe(['uid' => 'id', 'titulaire_id' => 'titulaire_id'])
        ->and(LigneMarche::colonnes(['uid', 'montant']))->toBeNull();
});

test('un fichier dont les colonnes ne sont pas reconnues laisse la table et sort en erreur', function (): void {
    marcheEnPlace();

    servirDecp((string) gzencode("a,b,c\n1,2,3\n"));

    expect(Artisan::call(ImporterMarches::NOM))->toBe(1)
        ->and(Artisan::all()[ImporterMarches::NOM]->bilan()->premiereErreur)->toContain('Colonnes DECP non reconnues')
        ->and(PublicContract::query()->pluck('uid')->all())->toBe(['ANCIEN']);
});

test('un fichier lu à moins de la moitié des marchés en place est refusé : la table reste et la tâche sort en erreur', function (): void {
    foreach (range(1, 10) as $numero) {
        marcheEnPlace("ANCIEN-{$numero}");
    }

    expect(importerMarches([ligneDecp(), ligneDecp(['uid' => 'M-2'])]))->toBe(1)
        ->and(Artisan::all()[ImporterMarches::NOM]->bilan()->premiereErreur)->toContain('Fichier tronqué')
        ->and(PublicContract::query()->count())->toBe(10)
        ->and(marche())->toBeNull();
});

test('l\'échange forcé passe outre la moitié des marchés en place', function (): void {
    foreach (range(1, 10) as $numero) {
        marcheEnPlace("ANCIEN-{$numero}");
    }

    servirDecp((string) gzencode(csvDecp([ligneDecp(), ligneDecp(['uid' => 'M-2'])])));

    expect(Artisan::call(ImporterMarches::NOM, ['--forcer-echange' => true]))->toBe(0)
        ->and(PublicContract::query()->orderBy('uid')->pluck('uid')->all())->toBe(['M-1', 'M-2']);
});

test('l\'échange forcé refuse encore un fichier sans aucun marché des entreprises connues', function (): void {
    marcheEnPlace();
    servirDecp((string) gzencode(csvDecp([ligneDecp(['titulaire_id' => SIREN_INCONNU_MARCHE])])));

    expect(Artisan::call(ImporterMarches::NOM, ['--forcer-echange' => true]))->toBe(1)
        ->and(Artisan::all()[ImporterMarches::NOM]->bilan()->premiereErreur)->toContain('Table jumelle vide')
        ->and(PublicContract::query()->pluck('uid')->all())->toBe(['ANCIEN']);
});

/**
 * Fichier compressé de 2 000 marchés, au contenu fixe : un octet abîmé tombe toujours au même endroit.
 */
function decpCompresseLong(): string
{
    $lignes = array_map(fn (int $numero): array => ligneDecp(['uid' => "M-{$numero}", 'objet' => hash('sha256', (string) $numero)]), range(1, 2000));

    return (string) gzencode(csvDecp($lignes));
}

test('un fichier compressé abîmé en son milieu laisse la table et sort en erreur', function (): void {
    marcheEnPlace();
    $octets = decpCompresseLong();
    $milieu = intdiv(strlen($octets), 2);

    servirDecp(substr($octets, 0, $milieu).str_repeat("\xFF", 64).substr($octets, $milieu + 64));

    expect(Artisan::call(ImporterMarches::NOM))->toBe(1)
        ->and(PublicContract::query()->pluck('uid')->all())->toBe(['ANCIEN']);
});

test('un fichier compressé coupé avant sa fin laisse la table et sort en erreur', function (): void {
    marcheEnPlace();
    $octets = decpCompresseLong();

    servirDecp(substr($octets, 0, intdiv(strlen($octets), 2)));

    expect(Artisan::call(ImporterMarches::NOM))->toBe(1)
        ->and(Artisan::all()[ImporterMarches::NOM]->bilan()->premiereErreur)->toContain('coupé avant sa fin')
        ->and(PublicContract::query()->pluck('uid')->all())->toBe(['ANCIEN']);
});

test('la moitié des marchés en place suffit', function (): void {
    foreach (range(1, 4) as $numero) {
        marcheEnPlace("ANCIEN-{$numero}");
    }

    expect(importerMarches([ligneDecp(), ligneDecp(['uid' => 'M-2'])]))->toBe(0)
        ->and(PublicContract::query()->count())->toBe(2);
});

test('un fichier sans aucun marché des entreprises connues est tenu pour tronqué : la table reste', function (): void {
    marcheEnPlace();

    expect(importerMarches([ligneDecp(['titulaire_id' => SIREN_INCONNU_MARCHE])]))->toBe(1)
        ->and(Artisan::all()[ImporterMarches::NOM]->bilan()->premiereErreur)->toContain('Fichier tronqué')
        ->and(PublicContract::query()->pluck('uid')->all())->toBe(['ANCIEN']);
});

test('une entreprise supprimée n\'est pas dans le périmètre', function (): void {
    Company::query()->where('siren', AUTRE_SIREN_MARCHE)->delete();

    importerMarches([ligneDecp(), ligneDecp(['uid' => 'M-2', 'titulaire_id' => AUTRE_SIREN_MARCHE])]);

    expect(PublicContract::query()->pluck('uid')->all())->toBe(['M-1']);
});

test('un téléchargement refusé laisse la table, ne laisse aucun fichier et sort en erreur', function (): void {
    marcheEnPlace();
    servirDecp('Service indisponible', 'text/plain', 503);

    expect(Artisan::call(ImporterMarches::NOM))->toBe(1)
        ->and(PublicContract::query()->pluck('uid')->all())->toBe(['ANCIEN'])
        ->and(File::allFiles($this->stockage))->toBe([]);
});

test('une page HTML servie avec un statut réussi n\'est pas lue', function (): void {
    marcheEnPlace();
    servirDecp('<html>Maintenance</html>', 'text/html');

    expect(Artisan::call(ImporterMarches::NOM))->toBe(1)
        ->and(PublicContract::query()->pluck('uid')->all())->toBe(['ANCIEN']);
});

test('le fichier téléchargé est supprimé après l\'import', function (): void {
    importerMarches([ligneDecp()]);

    expect(File::allFiles($this->stockage))->toBe([]);
});

test('un import en cours empêche le suivant : rien n\'est téléchargé ni touché', function (): void {
    marcheEnPlace();
    $verrou = Cache::lock('marches:importer', 60);
    $verrou->get();

    $client = MockClient::global([TelechargerFichier::class => MockResponse::make('inutile')]);

    expect(Artisan::call(ImporterMarches::NOM))->toBe(1)
        ->and(PublicContract::query()->pluck('uid')->all())->toBe(['ANCIEN']);
    $client->assertNothingSent();

    $verrou->release();
});

test('un échange coupé après le premier renommage est repris au passage suivant', function (): void {
    marcheEnPlace();
    Schema::rename('public_contracts', 'public_contracts_ancien');

    expect(importerMarches([ligneDecp()]))->toBe(0)
        ->and(Schema::hasTable('public_contracts_ancien'))->toBeFalse()
        ->and(PublicContract::query()->pluck('uid')->all())->toBe(['M-1'])
        ->and(PublicContract::chargement()->count())->toBe(0);
});

test('l\'index unique porte sur le marché et le titulaire, et la jumelle a les mêmes index', function (): void {
    $index = fn (string $table): array => collect(Schema::getIndexes($table))->mapWithKeys(fn (array $i): array => [$i['name'] => $i['columns']])->all();

    expect($index('public_contracts'))->toBe($index('public_contracts_chargement'))
        ->and($index('public_contracts')['public_contracts_uid_siren_unique'])->toBe(['uid', 'siren'])
        ->and($index('public_contracts'))->not->toHaveKey('public_contracts_uid_unique');
});
