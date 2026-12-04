<?php

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\InpiFichiers\ArchiveInpi;
use App\Domaines\Commun\AppelsExternes\InpiFichiers\ClientInpiFichiers;
use App\Domaines\Commun\AppelsExternes\InpiFichiers\StockInpi;
use App\Domaines\Commun\AppelsExternes\InpiFichiers\TransportEnEchec;
use App\Domaines\Commun\AppelsExternes\InpiFichiers\TransportFtp;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;
use JsonMachine\Exception\JsonMachineException;
use Tests\Support\AppelsExternes\TransportFtpEssai;
use Tests\Support\StocksInpiEssai;

/*
 * Serveur de fichiers de l'INPI (ADR-015, § Fichiers de l'INPI) : stock le plus récent, refus et
 * coupures comptés, archive écrite par un fichier partiel renommé, taille contrôlée.
 */

beforeEach(function (): void {
    Carbon::setTestNow('2026-11-30 10:00:00');
    Sleep::fake(syncWithCarbon: true);
    config([
        'services.inpi_fichiers.utilisateur' => 'utilisateur-essai',
        'services.inpi_fichiers.mot_de_passe' => 'mot-de-passe-essai',
        'appels_externes.services.inpi_fichiers' => ['par_minute' => 1000, 'envois' => 3, 'pause_ms' => 100],
    ]);
    $this->dossier = sys_get_temp_dir().'/cimeo-inpi-'.bin2hex(random_bytes(6));
    $this->chemin = $this->dossier.'/stock.zip';
});

afterEach(function (): void {
    File::deleteDirectory($this->dossier);
});

function clientInpi(TransportFtpEssai $transport): ClientInpiFichiers
{
    app()->instance(TransportFtp::class, $transport);

    return app(ClientInpiFichiers::class);
}

/** @return list<string> */
function fichiersDuDossier(string $dossier): array
{
    return is_dir($dossier) ? array_map(fn (SplFileInfo $fichier): string => $fichier->getFilename(), array_values(File::files($dossier))) : [];
}

test('le stock le plus récent d\'un jeu est le plus grand nom, corrigé compris, daté par son nom', function (): void {
    $transport = new TransportFtpEssai([
        'readme.txt' => 'notes',
        'stock_RNE_comptes_annuels_20250926_1000.zip' => 'ancien',
        'stock_RNE_comptes_annuels_20250926_1000_v2.zip' => 'corrigé',
        StocksInpiEssai::FORMALITES => 'formalites',
    ]);

    $stock = clientInpi($transport)->plusRecent(StockInpi::COMPTES_ANNUELS);

    expect($stock->nom)->toBe('stock_RNE_comptes_annuels_20250926_1000_v2.zip')
        ->and($stock->taille)->toBe(strlen('corrigé'))
        ->and($stock->date->toDateString())->toBe('2025-09-26')
        ->and($transport->echanges)->toBe([['lister', 'ftp://www.inpi.net/']]);
});

test('le listage réel du serveur se lit, dossier et lignes étrangères ignorés', function (): void {
    $listage = "drwxr-xr-x    2 ftp      ftp          4096 Jan 22  2026 archives\r\n"
        ."-rw-r--r--    1 ftp      ftp           284 Jan 22  2026 readme.txt\r\n"
        ."-rw-r--r--    1 ftp      ftp      4298343268 Mar 24  2026 stock_RNE_comptes_annuels_NIVEAU1_20260320_1400.zip\r\n"
        ."-rw-r--r--    1 ftp      ftp      15135083838 Oct 19 09:06 stock_RNE_formalites_NIVEAU1_20260304_1400.zip\r\n";

    $stock = StockInpi::plusRecent($listage, StockInpi::FORMALITES);

    expect($stock?->nom)->toBe('stock_RNE_formalites_NIVEAU1_20260304_1400.zip')
        ->and($stock?->taille)->toBe(15_135_083_838)
        ->and($stock?->date->toDateString())->toBe('2026-03-04')
        ->and(StockInpi::plusRecent("-rw-r--r--    1 ftp      ftp           284 Jan 22  2026 readme.txt\r\n", StockInpi::FORMALITES))->toBeNull()
        ->and(StockInpi::plusRecent("-rw-r--r--    1 ftp      ftp           284 Jan 22  2026 stock_RNE_formalites_/../../20260304_1400.zip\r\n", StockInpi::FORMALITES))->toBeNull()
        ->and(StockInpi::plusRecent("-rw-r--r--    1 ftp      ftp           284 Jan 22  2026 stock_RNE_formalites_..x_20260304_1400.zip\r\n", StockInpi::FORMALITES))->toBeNull();
});

test('un jeu absent du listage est un refus, qui n\'est pas une panne', function (): void {
    $transport = new TransportFtpEssai(['readme.txt' => 'notes']);

    expect(fn () => clientInpi($transport)->plusRecent(StockInpi::FORMALITES))
        ->toThrow(function (EchecAppelExterne $echec): void {
            expect($echec->statut)->toBe(403)->and($echec->estUnePanne())->toBeFalse();
        });
});

test('sans identifiants, rien ne part', function (): void {
    config(['services.inpi_fichiers.mot_de_passe' => null]);
    $transport = new TransportFtpEssai([StocksInpiEssai::FORMALITES => 'x']);

    expect(fn () => clientInpi($transport)->plusRecent(StockInpi::FORMALITES))->toThrow(EchecAppelExterne::class, 'identifiants absents')
        ->and($transport->echanges)->toBe([]);
});

test('appels coupés dans l\'environnement, rien ne part', function (): void {
    config(['appels_externes.actifs' => false]);
    $transport = new TransportFtpEssai([StocksInpiEssai::FORMALITES => 'x']);

    expect(fn () => clientInpi($transport)->plusRecent(StockInpi::FORMALITES))->toThrow(EchecAppelExterne::class, 'appels coupés')
        ->and($transport->echanges)->toBe([]);
});

test('une coupure est relancée après une pause, chaque essai passant par la limite', function (): void {
    $transport = (new TransportFtpEssai([StocksInpiEssai::FORMALITES => 'x']))->echouerPuis(new TransportEnEchec('Connection timed out', false));

    expect(clientInpi($transport)->plusRecent(StockInpi::FORMALITES)->nom)->toBe(StocksInpiEssai::FORMALITES)
        ->and($transport->echanges)->toHaveCount(2)
        ->and(RateLimiter::attempts('appels-externes:inpi_fichiers'))->toBe(2);
    Sleep::assertSequence([Sleep::for(100)->milliseconds()]);
});

test('des coupures au-delà des envois permis sont une panne', function (): void {
    $coupure = new TransportEnEchec('Connection timed out', false);
    $transport = (new TransportFtpEssai([StocksInpiEssai::FORMALITES => 'x']))->echouerPuis($coupure, $coupure, $coupure);

    expect(fn () => clientInpi($transport)->plusRecent(StockInpi::FORMALITES))
        ->toThrow(function (EchecAppelExterne $echec): void {
            expect($echec->statut)->toBeNull()->and($echec->estUnePanne())->toBeTrue();
        })
        ->and($transport->echanges)->toHaveCount(3);
});

test('des identifiants refusés ne sont pas relancés', function (): void {
    $transport = (new TransportFtpEssai([StocksInpiEssai::FORMALITES => 'x']))->echouerPuis(new TransportEnEchec('Login denied', true));

    expect(fn () => clientInpi($transport)->plusRecent(StockInpi::FORMALITES))
        ->toThrow(function (EchecAppelExterne $echec): void {
            expect($echec->statut)->toBe(403)->and($echec->motif)->toBe('Login denied');
        })
        ->and($transport->echanges)->toHaveCount(1);
});

test('l\'archive est écrite par un fichier partiel renommé', function (): void {
    $transport = new TransportFtpEssai([StocksInpiEssai::COMPTES => 'PK-contenu']);
    $client = clientInpi($transport);

    expect($client->telecharger($client->plusRecent(StockInpi::COMPTES_ANNUELS), $this->chemin))->toBeTrue()
        ->and(file_get_contents($this->chemin))->toBe('PK-contenu')
        ->and(fichiersDuDossier($this->dossier))->toBe(['stock.zip'])
        ->and($transport->echanges[1])->toBe(['telecharger', 'ftp://www.inpi.net/'.StocksInpiEssai::COMPTES]);
});

test('une archive déjà présente à la bonne taille n\'est pas retéléchargée', function (): void {
    File::ensureDirectoryExists($this->dossier);
    file_put_contents($this->chemin, 'PK-contenu');
    $transport = new TransportFtpEssai([StocksInpiEssai::COMPTES => 'PK-contenu']);
    $client = clientInpi($transport);

    expect($client->telecharger($client->plusRecent(StockInpi::COMPTES_ANNUELS), $this->chemin))->toBeFalse()
        ->and($transport->echanges)->toBe([['lister', 'ftp://www.inpi.net/']]);
});

test('une archive d\'une autre taille que le listage ne laisse aucun fichier', function (): void {
    $transport = new TransportFtpEssai([StocksInpiEssai::COMPTES => 'PK-contenu']);
    $client = clientInpi($transport);
    $annonce = new StockInpi(StocksInpiEssai::COMPTES, 99, $client->plusRecent(StockInpi::COMPTES_ANNUELS)->date);

    expect(fn () => $client->telecharger($annonce, $this->chemin))->toThrow(EchecAppelExterne::class, 'incomplète : 10 octets reçus sur 99')
        ->and(fichiersDuDossier($this->dossier))->toBe([]);
});

test('une coupure pendant le téléchargement ne laisse aucun fichier', function (): void {
    $coupure = new TransportEnEchec('Operation too slow', false);
    $transport = new TransportFtpEssai([StocksInpiEssai::COMPTES => 'PK-contenu']);
    $client = clientInpi($transport);
    $stock = $client->plusRecent(StockInpi::COMPTES_ANNUELS);
    $transport->echouerPuis($coupure, $coupure, $coupure);

    expect(fn () => $client->telecharger($stock, $this->chemin))->toThrow(EchecAppelExterne::class, 'Operation too slow')
        ->and(fichiersDuDossier($this->dossier))->toBe([]);
});

test('l\'archive se lit entrée par entrée, dans l\'ordre des noms, fiche par fiche', function (): void {
    File::ensureDirectoryExists($this->dossier);
    file_put_contents($this->chemin, StocksInpiEssai::archive([
        'stock_000002.json' => [['siren' => '3']],
        'stock_000001.json' => [['siren' => '1'], ['siren' => '2']],
        'lisezmoi.txt' => 'ignoré',
    ]));

    $entrees = ArchiveInpi::entrees($this->chemin);

    expect($entrees)->toBe(['stock_000001.json', 'stock_000002.json'])
        ->and(iterator_to_array(ArchiveInpi::fiches($this->chemin, $entrees[0]), false))->toBe([['siren' => '1'], ['siren' => '2']]);
});

test('une entrée finie par une virgule au lieu du crochet se lit en entier, sans erreur', function (): void {
    $longue = array_map(fn (int $i): array => ['siren' => (string) $i, 'texte' => str_repeat('x', 1000)], range(1, 3000));
    File::ensureDirectoryExists($this->dossier);
    file_put_contents($this->chemin, StocksInpiEssai::archive([
        'stock_000001.json' => '[{"siren":"1"},{"siren":"2"},'."\n",
        'stock_000002.json' => rtrim((string) json_encode($longue), ']').',',
    ]));

    expect(iterator_to_array(ArchiveInpi::fiches($this->chemin, 'stock_000001.json'), false))->toBe([['siren' => '1'], ['siren' => '2']])
        ->and(iterator_to_array(ArchiveInpi::fiches($this->chemin, 'stock_000002.json'), false))->toBe($longue);
});

test('les virgules et blancs en fin de morceau lu se recollent au morceau suivant', function (): void {
    // `[`, la première fiche et sa virgule font 8192 octets, chaque fiche suivante et sa virgule
    // aussi : chaque limite de lecture (8192 octets, ou 1 Mo) tombe juste après une virgule.
    $fiche = fn (int $octets): array => ['siren' => '1', 'texte' => str_repeat('x', $octets - strlen('{"siren":"1","texte":""}'))];
    $virgules = [$fiche(8190), ...array_map(fn (int $i): array => $fiche(8191), range(1, 300))];
    // Des textes faits d'espaces : une limite tombe forcément au milieu de blancs.
    $blancs = array_map(fn (int $i): array => ['siren' => (string) $i, 'texte' => 'JEAN'.str_repeat(' ', 20000).'PAUL'], range(1, 200));
    File::ensureDirectoryExists($this->dossier);
    file_put_contents($this->chemin, StocksInpiEssai::archive([
        'stock_000001.json' => (string) json_encode($virgules),
        'stock_000002.json' => (string) json_encode($blancs),
    ]));

    expect(substr((string) json_encode($virgules), 8191, 2))->toBe(',{')
        ->and(substr((string) json_encode($virgules), 1048575, 2))->toBe(',{')
        ->and(iterator_to_array(ArchiveInpi::fiches($this->chemin, 'stock_000001.json'), false))->toBe($virgules)
        ->and(iterator_to_array(ArchiveInpi::fiches($this->chemin, 'stock_000002.json'), false))->toBe($blancs);
});

test('une entrée coupée au milieu d\'une fiche reste une erreur, même après une virgule', function (string $contenu): void {
    File::ensureDirectoryExists($this->dossier);
    file_put_contents($this->chemin, StocksInpiEssai::archive(['stock_000001.json' => $contenu]));

    expect(fn () => iterator_to_array(ArchiveInpi::fiches($this->chemin, 'stock_000001.json'), false))->toThrow(JsonMachineException::class);
})->with([
    'après une virgule' => ['[{"siren":"1"},{"siren":"2",'],
    'sans virgule' => ['[{"siren":"1"},{"siren":"2"'],
]);

test('une archive illisible est une erreur', function (): void {
    File::ensureDirectoryExists($this->dossier);
    file_put_contents($this->chemin, 'pas une archive');

    expect(fn () => ArchiveInpi::entrees($this->chemin))->toThrow(RuntimeException::class, 'Archive illisible');
});
