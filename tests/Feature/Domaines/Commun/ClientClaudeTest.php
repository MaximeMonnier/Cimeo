<?php

use App\Domaines\Commun\AppelsExternes\Claude\ClientClaude;
use App\Domaines\Commun\AppelsExternes\Claude\CreerLot;
use App\Domaines\Commun\AppelsExternes\Claude\LireLot;
use App\Domaines\Commun\AppelsExternes\Claude\LireResultats;
use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

/**
 * Client des lots de Claude (ADR-014) : lot créé, état relevé, résultats JSONL téléchargés puis
 * lus ligne par ligne, fichier supprimé.
 */
const ADRESSE_RESULTATS = 'https://api.anthropic.com/v1/messages/batches/msgbatch_01/results';

beforeEach(function (): void {
    Sleep::fake(syncWithCarbon: true);
    Storage::fake('entreprises');
    config(['services.anthropic.key' => 'cle-de-test']);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

function clientClaude(): ClientClaude
{
    return app(ClientClaude::class);
}

/**
 * @param  array<class-string, MockResponse>  $reponses
 */
function claudeRepond(array $reponses): MockClient
{
    MockClient::destroyGlobal();

    return MockClient::global($reponses);
}

function uneDemande(string $id = '12'): array
{
    return ['custom_id' => $id, 'params' => ['model' => 'claude-sonnet-5-5', 'max_tokens' => 1024, 'messages' => []]];
}

function jsonl(array ...$lignes): string
{
    return implode("\n", array_map(fn (array $ligne): string => json_encode($ligne), $lignes))."\n";
}

test('un lot créé envoie les demandes avec la clé et la version de l\'API, et rend son identifiant', function (): void {
    $client = claudeRepond([CreerLot::class => MockResponse::make(['id' => 'msgbatch_01', 'processing_status' => 'in_progress'])]);

    expect(clientClaude()->creerLot([uneDemande('12'), uneDemande('13')]))->toBe('msgbatch_01');

    $client->assertSent(function (CreerLot $requete, $reponse): bool {
        $envoi = $reponse->getPendingRequest();

        return $envoi->getUrl() === 'https://api.anthropic.com/v1/messages/batches'
            && $envoi->headers()->get('x-api-key') === 'cle-de-test'
            && $envoi->headers()->get('anthropic-version') === '2023-06-01'
            && array_column($requete->body()->all()['requests'], 'custom_id') === ['12', '13'];
    });
});

test('une création de lot sans identifiant lisible est un échec', function (array $corps): void {
    claudeRepond([CreerLot::class => MockResponse::make($corps)]);

    expect(fn () => clientClaude()->creerLot([uneDemande()]))->toThrow(EchecAppelExterne::class);
})->with([
    'identifiant absent' => [['processing_status' => 'in_progress']],
    'identifiant non texte' => [['id' => 12]],
    'identifiant qui sortirait de l\'adresse' => [['id' => '../x']],
]);

test('une création de lot refusée est un échec, jamais un identifiant', function (): void {
    claudeRepond([CreerLot::class => MockResponse::make(['error' => ['type' => 'invalid_request_error']], 400)]);

    expect(fn () => clientClaude()->creerLot([uneDemande()]))->toThrow(function (EchecAppelExterne $echec): void {
        expect($echec->statut)->toBe(400)->and($echec->service)->toBe('claude_creation');
    });
});

test('un lot en cours n\'a pas encore d\'adresse de résultats', function (): void {
    claudeRepond([LireLot::class => MockResponse::make(['id' => 'msgbatch_01', 'processing_status' => 'in_progress', 'results_url' => null])]);

    expect(clientClaude()->lot('msgbatch_01'))->toBe(['statut' => 'in_progress', 'resultats' => null]);
});

test('un lot terminé rend l\'adresse de ses résultats', function (): void {
    claudeRepond([LireLot::class => MockResponse::make(['id' => 'msgbatch_01', 'processing_status' => 'ended', 'results_url' => ADRESSE_RESULTATS])]);

    expect(clientClaude()->lot('msgbatch_01'))->toBe(['statut' => 'ended', 'resultats' => ADRESSE_RESULTATS]);
});

test('un lot que l\'API ignore rend null, sans échec', function (): void {
    claudeRepond([LireLot::class => MockResponse::make(['error' => ['type' => 'not_found_error']], 404)]);

    expect(clientClaude()->lot('msgbatch_01'))->toBeNull();
});

test('un état de lot illisible ou un identifiant de lot qui sortirait de l\'adresse est un échec, sans envoi', function (): void {
    $client = claudeRepond([LireLot::class => MockResponse::make(['id' => 'msgbatch_01', 'processing_status' => ['ended']])]);

    expect(fn () => clientClaude()->lot('msgbatch_01'))->toThrow(EchecAppelExterne::class);
    $client->assertSentCount(1);

    expect(fn () => clientClaude()->lot('../../autre'))->toThrow(EchecAppelExterne::class);
    $client->assertSentCount(1);
});

test('les résultats se téléchargent, se lisent ligne par ligne, et le fichier est supprimé', function (): void {
    claudeRepond([LireResultats::class => MockResponse::make(
        jsonl(['custom_id' => '12', 'result' => ['type' => 'succeeded']], ['custom_id' => '13', 'result' => ['type' => 'errored']]),
        200,
        ['Content-Type' => 'application/binary'],
    )]);
    $lues = [];

    $illisibles = clientClaude()->lireLesResultats('msgbatch_01', ADRESSE_RESULTATS, function (array $ligne) use (&$lues): void {
        // Le fichier est sur le disque pendant la lecture.
        expect(Storage::disk('entreprises')->exists('claude/lots/msgbatch_01.jsonl'))->toBeTrue();
        $lues[] = $ligne['custom_id'].':'.$ligne['result']['type'];
    });

    expect($lues)->toBe(['12:succeeded', '13:errored'])
        ->and($illisibles)->toBe(0)
        ->and(Storage::disk('entreprises')->allFiles())->toBe([]);
});

test('une ligne qui n\'est pas du JSON est comptée, sans arrêter la lecture', function (): void {
    claudeRepond([LireResultats::class => MockResponse::make(
        jsonl(['custom_id' => '12'])."pas du json\n\n".jsonl(['custom_id' => '13']),
        200,
        ['Content-Type' => 'application/x-jsonl'],
    )]);
    $lues = [];

    $illisibles = clientClaude()->lireLesResultats('msgbatch_01', ADRESSE_RESULTATS, function (array $ligne) use (&$lues): void {
        $lues[] = $ligne['custom_id'];
    });

    expect($lues)->toBe(['12', '13'])->and($illisibles)->toBe(1);
});

test('le fichier des résultats est supprimé même quand la lecture échoue', function (): void {
    claudeRepond([LireResultats::class => MockResponse::make(jsonl(['custom_id' => '12']), 200, ['Content-Type' => 'application/octet-stream'])]);

    expect(fn () => clientClaude()->lireLesResultats('msgbatch_01', ADRESSE_RESULTATS, function (): void {
        throw new RuntimeException('écriture impossible');
    }))->toThrow(RuntimeException::class)
        ->and(Storage::disk('entreprises')->allFiles())->toBe([]);
});

test('des résultats d\'un type non accepté ou refusés sont un échec, sans fichier', function (MockResponse $reponse): void {
    claudeRepond([LireResultats::class => $reponse]);

    expect(fn () => clientClaude()->lireLesResultats('msgbatch_01', ADRESSE_RESULTATS, fn (array $ligne) => null))->toThrow(EchecAppelExterne::class)
        ->and(Storage::disk('entreprises')->allFiles())->toBe([]);
})->with([
    'page HTML' => [fn (): MockResponse => MockResponse::make('<html>', 200, ['Content-Type' => 'text/html'])],
    'refus' => [fn (): MockResponse => MockResponse::make('{}', 403, ['Content-Type' => 'application/json'])],
    'redirection, jamais suivie' => [fn (): MockResponse => MockResponse::make('', 302, ['Location' => 'https://exemple.test/vol'])],
]);

test('les résultats ne se lisent que sur api.anthropic.com, en https, sans identifiants dans l\'adresse', function (string $adresse): void {
    $client = claudeRepond([LireResultats::class => MockResponse::make('{}', 200, ['Content-Type' => 'application/binary'])]);

    expect(fn () => clientClaude()->lireLesResultats('msgbatch_01', $adresse, fn (array $ligne) => null))->toThrow(EchecAppelExterne::class);
    $client->assertNothingSent();
})->with([
    'autre hôte' => 'https://exemple.test/v1/messages/batches/msgbatch_01/results',
    'sous-domaine' => 'https://api.anthropic.com.exemple.test/results',
    'http' => 'http://api.anthropic.com/v1/messages/batches/msgbatch_01/results',
    'identifiants' => 'https://api.anthropic.com@exemple.test/results',
]);

test('la requête des résultats ne suit aucune redirection : x-api-key irait à un autre hôte', function (): void {
    expect((new LireResultats(ADRESSE_RESULTATS))->config()->get('allow_redirects'))->toBeFalse()
        ->and(fn () => new LireResultats('https://exemple.test/results'))->toThrow(LogicException::class);
});

test('le service claude est déclaré pour la porte', function (): void {
    expect(config('appels_externes.services.claude'))->toBe(['par_minute' => 30, 'envois' => 3, 'pause_ms' => 2000])
        ->and(config('appels_externes.services.claude_creation.envois'))->toBe(1);
});
