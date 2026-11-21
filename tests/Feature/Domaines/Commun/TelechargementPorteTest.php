<?php

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Support\AppelsExternes\LireEssai;
use Tests\Support\AppelsExternes\ServiceEssaiConnector;

beforeEach(function (): void {
    Carbon::setTestNow('2026-11-08 10:00:00');
    Sleep::fake(syncWithCarbon: true);
    config(['appels_externes.services.essai' => ['par_minute' => 1000, 'envois' => 3, 'pause_ms' => 100]]);
    $this->dossier = sys_get_temp_dir().'/cimeo-telechargement-'.bin2hex(random_bytes(6));
    $this->chemin = $this->dossier.'/2026-11/stock.zip';
});

afterEach(function (): void {
    File::deleteDirectory($this->dossier);
});

function reponseArchive(string $corps = 'PK-contenu', array $entetes = ['Content-Type' => 'application/zip'], int $statut = 200): MockResponse
{
    return MockResponse::make($corps, $statut, $entetes);
}

/**
 * @param  list<string>  $types
 */
function telechargerDuServiceEssai(MockClient $client, string $chemin, array $types = ['application/zip'], string $service = 'essai'): void
{
    app(Porte::class)->telecharger($service, (new ServiceEssaiConnector)->withMockClient($client), new LireEssai, $chemin, $types);
}

/** @return list<string> les fichiers restés dans le dossier, chemins relatifs */
function fichiersDe(string $dossier): array
{
    if (! is_dir($dossier)) {
        return [];
    }

    return array_map(fn (SplFileInfo $fichier): string => $fichier->getRelativePathname(), array_values(File::allFiles($dossier)));
}

test('un 200 écrit le fichier, dossier créé, sans fichier partiel', function (): void {
    $client = new MockClient([reponseArchive('PK-contenu', ['Content-Type' => 'application/zip', 'Content-Length' => '10'])]);

    telechargerDuServiceEssai($client, $this->chemin);

    expect(file_get_contents($this->chemin))->toBe('PK-contenu')
        ->and(fichiersDe($this->dossier))->toBe(['2026-11/stock.zip']);
    $client->assertSentCount(1);
});

test('un type suivi de paramètres est lu sans eux', function (): void {
    telechargerDuServiceEssai(new MockClient([reponseArchive(entetes: ['Content-Type' => 'Application/Zip; charset=binary'])]), $this->chemin);

    expect(file_get_contents($this->chemin))->toBe('PK-contenu');
});

test('un 503 puis un 200 est relancé et écrit le fichier, chaque essai passant par la limite', function (): void {
    $client = new MockClient([reponseArchive('panne', ['Content-Type' => 'text/html'], 503), reponseArchive()]);

    telechargerDuServiceEssai($client, $this->chemin);

    expect(file_get_contents($this->chemin))->toBe('PK-contenu');
    $client->assertSentCount(2);
    Sleep::assertSequence([Sleep::for(100)->milliseconds()]);
    expect(RateLimiter::attempts('appels-externes:essai'))->toBe(2);
});

test('un fichier annoncé doit exister : un 404 est un échec, en un seul envoi', function (): void {
    $client = new MockClient([reponseArchive('absent', ['Content-Type' => 'text/html'], 404)]);

    expect(fn () => telechargerDuServiceEssai($client, $this->chemin))
        ->toThrow(function (EchecAppelExterne $echec): void {
            expect($echec->motif)->toBe('refusée')
                ->and($echec->statut)->toBe(404);
        });

    expect(fichiersDe($this->dossier))->toBe([]);
    $client->assertSentCount(1);
});

test('un échec ne laisse aucun fichier, ni partiel ni final', function (MockResponse $reponse, string $motif): void {
    expect(fn () => telechargerDuServiceEssai(new MockClient([$reponse]), $this->chemin))
        ->toThrow(function (EchecAppelExterne $echec) use ($motif): void {
            expect($echec->motif)->toBe($motif)
                ->and($echec->statut)->toBe(200)
                ->and($echec->service)->toBe('essai');
        });

    expect(fichiersDe($this->dossier))->toBe([]);
})->with([
    'corps vide' => fn (): array => [reponseArchive(''), 'vide'],
    'corps plus court que annoncé' => fn (): array => [reponseArchive('PK', ['Content-Type' => 'application/zip', 'Content-Length' => '10']), 'incomplète'],
    'type non accepté' => fn (): array => [reponseArchive('<html>maintenance</html>', ['Content-Type' => 'text/html']), 'type non accepté'],
    'sans type' => fn (): array => [reponseArchive(entetes: []), 'type non accepté'],
]);

test('un échec laisse intact le fichier d\'un téléchargement précédent', function (): void {
    telechargerDuServiceEssai(new MockClient([reponseArchive('ancien')]), $this->chemin);

    expect(fn () => telechargerDuServiceEssai(new MockClient([reponseArchive('')]), $this->chemin))->toThrow(EchecAppelExterne::class);

    expect(file_get_contents($this->chemin))->toBe('ancien')
        ->and(fichiersDe($this->dossier))->toBe(['2026-11/stock.zip']);
});

test('une écriture impossible est un échec, sans fichier partiel', function (): void {
    File::ensureDirectoryExists($this->dossier);
    file_put_contents($this->dossier.'/occupe', 'un fichier, pas un dossier');

    expect(fn () => telechargerDuServiceEssai(new MockClient([reponseArchive()]), $this->dossier.'/occupe/stock.zip'))
        ->toThrow(function (EchecAppelExterne $echec): void {
            expect($echec->motif)->toBe('interrompue')
                ->and($echec->getPrevious())->not->toBeNull();
        });

    expect(fichiersDe($this->dossier))->toBe(['occupe']);
});

test('un service non déclaré est refusé sans envoi', function (): void {
    $client = new MockClient([reponseArchive()]);

    expect(fn () => telechargerDuServiceEssai($client, $this->chemin, service: 'inconnu'))->toThrow(LogicException::class);

    $client->assertNothingSent();
});

test('un téléchargement sans type accepté est refusé sans envoi', function (): void {
    $client = new MockClient([reponseArchive()]);

    expect(fn () => telechargerDuServiceEssai($client, $this->chemin, []))->toThrow(LogicException::class);

    $client->assertNothingSent();
});

test('un téléchargement est refusé pendant une comparaison, sans envoi', function (): void {
    $client = new MockClient([reponseArchive()]);

    expect(fn () => app(Porte::class)->sansAppels(fn () => telechargerDuServiceEssai($client, $this->chemin)))
        ->toThrow(function (EchecAppelExterne $echec): void {
            expect($echec->motif)->toBe('appel refusé pendant une comparaison');
        });

    $client->assertNothingSent();
    expect(fichiersDe($this->dossier))->toBe([]);
});

test('une requête déjà passée par la porte est refusée sans envoi', function (): void {
    $client = new MockClient([reponseArchive(), reponseArchive()]);
    $connecteur = (new ServiceEssaiConnector)->withMockClient($client);
    $requete = new LireEssai;
    $porte = app(Porte::class);

    $porte->telecharger('essai', $connecteur, $requete, $this->chemin, ['application/zip']);

    expect(fn () => $porte->telecharger('essai', $connecteur, $requete, $this->chemin, ['application/zip']))
        ->toThrow(LogicException::class);

    $client->assertSentCount(1);
});

test('le corps est demandé en flux', function (): void {
    $client = new MockClient([reponseArchive()]);

    telechargerDuServiceEssai($client, $this->chemin);

    expect($client->getLastPendingRequest()->config()->get('stream'))->toBeTrue();
});
