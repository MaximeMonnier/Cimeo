<?php

use App\Domaines\Commun\AppelsExternes\DataGouv\FichiersSirene;
use App\Domaines\Commun\AppelsExternes\DataGouv\LireJeuSirene;
use App\Domaines\Commun\AppelsExternes\DataGouv\TelechargerFichier;
use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;
use GuzzleHttp\Exception\RequestException as GuzzleRequestException;
use GuzzleHttp\Psr7\Request as GuzzleRequest;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use GuzzleHttp\Psr7\Uri;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Support\DataGouvPayload;

beforeEach(function (): void {
    Sleep::fake();
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

function fichiersDuMoisRepondus(array $corps): array
{
    MockClient::global([LireJeuSirene::class => MockResponse::make($corps)]);

    return FichiersSirene::duMois(app(Porte::class));
}

/** @param  array<string, mixed>  $remplace  champs de la ressource StockUniteLegale à remplacer */
function jeuAvecUnitesLegales(array $remplace): array
{
    $ressources = DataGouvPayload::ressources();
    $ressources[0] = $remplace + $ressources[0];

    return DataGouvPayload::jeuSirene($ressources);
}

test('les archives CSV du mois sont choisies, parquet, historiques et dessins écartés', function (): void {
    expect(fichiersDuMoisRepondus(DataGouvPayload::jeuSirene()))->toBe([
        'StockUniteLegale' => ['adresse' => DataGouvPayload::UNITES_LEGALES, 'taille' => 984970049, 'mois' => '2026-11-01'],
        'StockEtablissement' => ['adresse' => DataGouvPayload::ETABLISSEMENTS, 'taille' => 2892689384, 'mois' => '2026-11-01'],
    ]);
});

test('la fiche du jeu est demandée au service datagouv, à son adresse', function (): void {
    $client = MockClient::global([LireJeuSirene::class => MockResponse::make(DataGouvPayload::jeuSirene())]);

    FichiersSirene::duMois(app(Porte::class));

    $client->assertSent(fn ($requete, $reponse): bool => $reponse->getPendingRequest()->getUrl()
        === 'https://www.data.gouv.fr/api/1/datasets/base-sirene-des-entreprises-et-de-leurs-etablissements-siren-siret/');
    expect(RateLimiter::attempts('appels-externes:datagouv'))->toBe(1);
});

test('deux mois publiés : le plus récent est retenu', function (): void {
    $ressources = DataGouvPayload::ressources();
    $ressources[] = DataGouvPayload::ressource('Sirene : Fichier StockUniteLegale - 01 octobre 2026', 'zip', DataGouvPayload::BASE.'20261003-091933/stock-stockunitelegale-csv.zip', 980000000);

    expect(fichiersDuMoisRepondus(DataGouvPayload::jeuSirene($ressources))['StockUniteLegale']['mois'])->toBe('2026-11-01');
});

test('une ressource absente est un échec', function (array $ressources, string $motif): void {
    expect(fn () => fichiersDuMoisRepondus(DataGouvPayload::jeuSirene($ressources)))
        ->toThrow(function (EchecAppelExterne $echec) use ($motif): void {
            expect($echec->motif)->toBe($motif)
                ->and($echec->service)->toBe('datagouv');
        });
})->with([
    'aucune ressource' => fn (): array => [[], 'ressource absente : StockUniteLegale'],
    'établissements en parquet seul' => fn (): array => [
        array_values(array_filter(DataGouvPayload::ressources(), fn (array $r): bool => $r['url'] !== DataGouvPayload::ETABLISSEMENTS)),
        'ressource absente : StockEtablissement',
    ],
]);

test('un mois illisible dans le titre est un échec', function (string $titre): void {
    expect(fn () => fichiersDuMoisRepondus(jeuAvecUnitesLegales(['title' => $titre])))
        ->toThrow(function (EchecAppelExterne $echec) use ($titre): void {
            expect($echec->motif)->toBe("mois illisible : {$titre}");
        });
})->with([
    'Sirene : Fichier StockUniteLegale - novembre 2026',
    'Sirene : Fichier StockUniteLegale - 01 brumaire 2026',
    'Sirene : Fichier StockUniteLegale - 31 novembre 2026',
]);

test('une ressource mal formée est un échec', function (array $remplace): void {
    expect(fn () => fichiersDuMoisRepondus(jeuAvecUnitesLegales($remplace)))
        ->toThrow(function (EchecAppelExterne $echec): void {
            expect($echec->motif)->toBe('ressource mal formée : StockUniteLegale');
        });
})->with([
    'adresse hors de data.gouv.fr' => [['url' => 'https://exemple.test/stock-stockunitelegale-csv.zip']],
    'adresse en http' => [['url' => 'http://static.data.gouv.fr/stock.zip']],
    'taille absente' => [['filesize' => null]],
]);

test('une fiche introuvable est refusée, jamais lue comme vide', function (): void {
    MockClient::global([LireJeuSirene::class => MockResponse::make(['message' => 'Not found'], 404)]);

    expect(fn () => FichiersSirene::duMois(app(Porte::class)))
        ->toThrow(function (EchecAppelExterne $echec): void {
            expect($echec->motif)->toBe('refusée')
                ->and($echec->statut)->toBe(404);
        });
});

test('une fiche sans ressources est mal formée', function (): void {
    expect(fn () => fichiersDuMoisRepondus(['id' => 'jeu']))
        ->toThrow(function (EchecAppelExterne $echec): void {
            expect($echec->motif)->toBe('mal formée');
        });
});

test('un fichier du mois se télécharge par la porte, service datagouv_fichiers', function (): void {
    $dossier = sys_get_temp_dir().'/cimeo-sirene-'.bin2hex(random_bytes(6));
    $client = MockClient::global([TelechargerFichier::class => MockResponse::make('PK-unites', 200, ['Content-Type' => 'application/zip'])]);

    try {
        expect(FichiersSirene::telecharger(app(Porte::class), DataGouvPayload::UNITES_LEGALES, 9, $dossier.'/2026-11/StockUniteLegale.zip'))->toBeTrue()
            ->and(file_get_contents($dossier.'/2026-11/StockUniteLegale.zip'))->toBe('PK-unites');
        $client->assertSent(fn ($requete, $reponse): bool => $reponse->getPendingRequest()->getUrl() === DataGouvPayload::UNITES_LEGALES
            && $reponse->getPendingRequest()->config()->get('timeout') === 60
            && $reponse->getPendingRequest()->config()->get('read_timeout') === 60
            && $reponse->getPendingRequest()->config()->get('allow_redirects')['protocols'] === ['https']);
        expect(RateLimiter::attempts('appels-externes:datagouv_fichiers'))->toBe(1);
    } finally {
        File::deleteDirectory($dossier);
    }
});

test('une archive déjà présente et de la taille annoncée n\'est pas retéléchargée ; d\'une autre taille, elle l\'est', function (int $taille, bool $telechargee, string $contenu): void {
    $dossier = sys_get_temp_dir().'/cimeo-sirene-'.bin2hex(random_bytes(6));
    $chemin = $dossier.'/2026-11/StockUniteLegale.zip';
    File::ensureDirectoryExists(dirname($chemin));
    file_put_contents($chemin, 'PK-ancien');
    $client = MockClient::global([TelechargerFichier::class => MockResponse::make('PK-unites', 200, ['Content-Type' => 'application/zip'])]);

    try {
        expect(FichiersSirene::telecharger(app(Porte::class), DataGouvPayload::UNITES_LEGALES, $taille, $chemin))->toBe($telechargee)
            ->and(file_get_contents($chemin))->toBe($contenu);
        $client->assertSentCount($telechargee ? 1 : 0);
    } finally {
        File::deleteDirectory($dossier);
    }
})->with([
    'même taille' => [9, false, 'PK-ancien'],
    'archive incomplète' => [12, true, 'PK-unites'],
]);

test('une redirection n\'est suivie que vers une adresse admise', function (string $adresse, bool $suivie): void {
    $requete = new GuzzleRequest('GET', DataGouvPayload::UNITES_LEGALES);
    $controle = fn () => TelechargerFichier::controlerRedirection($requete, new GuzzleResponse(302), new Uri($adresse));

    $suivie ? expect($controle())->toBeNull() : expect($controle)->toThrow(GuzzleRequestException::class);
})->with([
    'autre fichier de data.gouv.fr' => ['https://object.files.data.gouv.fr/stock.zip', true],
    'hors de data.gouv.fr' => ['https://exemple.test/stock.zip', false],
]);

test('une adresse hors de data.gouv.fr n\'est jamais demandée', function (string $adresse): void {
    expect(fn () => new TelechargerFichier($adresse))->toThrow(LogicException::class);
})->with([
    'https://exemple.test/stock.zip',
    'https://data.gouv.fr.exemple.test/stock.zip',
    'http://static.data.gouv.fr/stock.zip',
    'stock.zip',
]);
