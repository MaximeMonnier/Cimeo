<?php

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\LimiteDebit;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Domaines\Commun\AppelsExternes\ReponseExterne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;
use Saloon\CachePlugin\Contracts\Cacheable;
use Saloon\CachePlugin\Contracts\Driver;
use Saloon\CachePlugin\Drivers\LaravelCacheDriver;
use Saloon\CachePlugin\Traits\HasCaching;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Tests\Support\AppelsExternes\LireEssai;
use Tests\Support\AppelsExternes\ServiceEssaiConnector;

beforeEach(function (): void {
    Carbon::setTestNow('2026-11-08 10:00:00');
    Sleep::fake(syncWithCarbon: true);
    config(['appels_externes.services.essai' => ['par_minute' => 1000, 'envois' => 3, 'pause_ms' => 100]]);
});

/**
 * @param  list<string>  $champs
 * @param  list<int>  $introuvables
 */
function envoyerAuServiceEssai(MockClient $client, array $champs = ['id'], array $introuvables = [404]): ReponseExterne
{
    return app(Porte::class)->envoyer('essai', (new ServiceEssaiConnector)->withMockClient($client), new LireEssai, $champs, $introuvables);
}

function coupureReseau(): MockResponse
{
    return MockResponse::make()->throw(
        fn (PendingRequest $attente): FatalRequestException => new FatalRequestException(new RuntimeException('coupure'), $attente)
    );
}

test('une réponse réussie avec chaque champ attendu est rendue', function (): void {
    $client = new MockClient([MockResponse::make(['id' => 7, 'siege' => ['ville' => 'Lyon']])]);

    $reponse = envoyerAuServiceEssai($client, ['id', 'siege.ville']);

    expect($reponse->statut)->toBe(200)
        ->and($reponse->corps)->toBe(['id' => 7, 'siege' => ['ville' => 'Lyon']])
        ->and($reponse->introuvable)->toBeFalse();
    $client->assertSentCount(1);
});

test('une réponse réussie sans un champ attendu est mal formée', function (): void {
    expect(fn () => envoyerAuServiceEssai(new MockClient([MockResponse::make(['autre' => 1])])))
        ->toThrow(function (EchecAppelExterne $echec): void {
            expect($echec->motif)->toBe('mal formée')
                ->and($echec->statut)->toBe(200)
                ->and($echec->service)->toBe('essai');
        });
});

test('un corps qui n\'est pas du JSON est mal formé', function (): void {
    expect(fn () => envoyerAuServiceEssai(new MockClient([MockResponse::make('<html>panne</html>')])))
        ->toThrow(function (EchecAppelExterne $echec): void {
            expect($echec->motif)->toBe('mal formée');
        });
});

test('un corps JSON qui n\'est ni objet ni liste est mal formé', function (string $corps): void {
    expect(fn () => envoyerAuServiceEssai(new MockClient([MockResponse::make($corps)])))
        ->toThrow(function (EchecAppelExterne $echec): void {
            expect($echec->motif)->toBe('mal formée');
        });
})->with(['"texte"', '12', '0', 'null']);

test('un corps vide est mal formé', function (): void {
    expect(fn () => envoyerAuServiceEssai(new MockClient([MockResponse::make('')])))
        ->toThrow(function (EchecAppelExterne $echec): void {
            expect($echec->motif)->toBe('mal formée');
        });
});

test('un champ omissible peut manquer à un objet JSON, mais pas à un corps qui n\'en est pas un', function (): void {
    $envoyer = fn (MockResponse $reponse): ReponseExterne => app(Porte::class)->envoyer(
        'essai',
        (new ServiceEssaiConnector)->withMockClient(new MockClient([$reponse])),
        new LireEssai,
        ['id'],
        champsOmissibles: true,
    );

    expect($envoyer(MockResponse::make(['autre' => 1]))->corps)->toBe(['autre' => 1])
        ->and($envoyer(MockResponse::make('{}'))->corps)->toBe([])
        ->and($envoyer(MockResponse::make('[]'))->corps)->toBe([])
        ->and($envoyer(MockResponse::make(['id' => 7]))->corps)->toBe(['id' => 7])
        ->and(fn () => $envoyer(MockResponse::make('<html>panne</html>')))->toThrow(function (EchecAppelExterne $echec): void {
            expect($echec->motif)->toBe('mal formée');
        })
        ->and(fn () => $envoyer(MockResponse::make('12')))->toThrow(EchecAppelExterne::class)
        ->and(fn () => $envoyer(MockResponse::make('')))->toThrow(function (EchecAppelExterne $echec): void {
            expect($echec->motif)->toBe('mal formée');
        });
});

test('un appel sans champ attendu est refusé sans envoi', function (): void {
    $client = new MockClient([MockResponse::make(['id' => 1])]);

    expect(fn () => envoyerAuServiceEssai($client, []))->toThrow(LogicException::class);

    $client->assertNothingSent();
});

test('un 404 rend une réponse introuvable, en un seul envoi', function (): void {
    $client = new MockClient([MockResponse::make(['erreur' => 'absent'], 404)]);

    $reponse = envoyerAuServiceEssai($client);

    expect($reponse->introuvable)->toBeTrue()
        ->and($reponse->statut)->toBe(404)
        ->and($reponse->corps)->toBe([]);
    $client->assertSentCount(1);
    Sleep::assertNeverSlept();
});

test('les statuts introuvables se déclarent à l\'appel', function (): void {
    $client = new MockClient([MockResponse::make([], 410)]);

    expect(envoyerAuServiceEssai($client, introuvables: [404, 410])->introuvable)->toBeTrue();

    expect(fn () => envoyerAuServiceEssai(new MockClient([MockResponse::make([], 404)]), introuvables: [410]))
        ->toThrow(function (EchecAppelExterne $echec): void {
            expect($echec->motif)->toBe('refusée');
        });
});

test('un 400 est refusé, en un seul envoi', function (): void {
    $client = new MockClient([MockResponse::make(['erreur' => 'mauvaise'], 400)]);

    expect(fn () => envoyerAuServiceEssai($client))
        ->toThrow(function (EchecAppelExterne $echec): void {
            expect($echec->motif)->toBe('refusée')
                ->and($echec->statut)->toBe(400);
        });

    $client->assertSentCount(1);
    Sleep::assertNeverSlept();
});

test('un 503 puis un 200 rend la réponse au deuxième envoi, chaque essai passant par la limite', function (): void {
    $client = new MockClient([MockResponse::make([], 503), MockResponse::make(['id' => 7])]);

    expect(envoyerAuServiceEssai($client)->corps)->toBe(['id' => 7]);

    $client->assertSentCount(2);
    Sleep::assertSequence([Sleep::for(100)->milliseconds()]);
    expect(RateLimiter::attempts('appels-externes:essai'))->toBe(2);
});

test('un 503 à chaque envoi échoue après exactement le nombre d\'envois déclaré, la pause doublant', function (): void {
    $client = new MockClient([MockResponse::make([], 503), MockResponse::make([], 503), MockResponse::make([], 503)]);

    expect(fn () => envoyerAuServiceEssai($client))
        ->toThrow(function (EchecAppelExterne $echec): void {
            expect($echec->motif)->toBe('refusée')
                ->and($echec->statut)->toBe(503);
        });

    $client->assertSentCount(3);
    Sleep::assertSequence([Sleep::for(100)->milliseconds(), Sleep::for(200)->milliseconds()]);
});

test('une erreur réseau à chaque envoi échoue après le nombre d\'envois déclaré', function (): void {
    $envois = 0;
    $client = new MockClient([LireEssai::class => function () use (&$envois): MockResponse {
        $envois++;

        return coupureReseau();
    }]);

    expect(fn () => envoyerAuServiceEssai($client))
        ->toThrow(function (EchecAppelExterne $echec): void {
            expect($echec->motif)->toBe('réseau')
                ->and($echec->statut)->toBeNull()
                ->and($echec->getPrevious())->toBeInstanceOf(FatalRequestException::class);
        });

    expect($envois)->toBe(3);
    Sleep::assertSequence([Sleep::for(100)->milliseconds(), Sleep::for(200)->milliseconds()]);
});

test('la pause qui double est plafonnée à 60 secondes', function (): void {
    config(['appels_externes.services.essai.pause_ms' => 40000]);
    $client = new MockClient([MockResponse::make([], 503), MockResponse::make([], 503), MockResponse::make([], 503)]);

    expect(fn () => envoyerAuServiceEssai($client))->toThrow(EchecAppelExterne::class);

    Sleep::assertSequence([Sleep::for(40)->seconds(), Sleep::for(60)->seconds()]);
});

test('un 429 attend le Retry-After avant le deuxième envoi', function (): void {
    $client = new MockClient([MockResponse::make([], 429, ['Retry-After' => '5']), MockResponse::make(['id' => 7])]);

    envoyerAuServiceEssai($client);

    $client->assertSentCount(2);
    Sleep::assertSequence([Sleep::for(5)->seconds()]);
});

test('un Retry-After trop long est plafonné à 60 secondes', function (): void {
    $client = new MockClient([MockResponse::make([], 429, ['Retry-After' => '600']), MockResponse::make(['id' => 7])]);

    envoyerAuServiceEssai($client);

    Sleep::assertSequence([Sleep::for(60)->seconds()]);
});

test('un Retry-After plus court que la pause ne l\'abrège pas', function (): void {
    config(['appels_externes.services.essai.pause_ms' => 8000]);
    $client = new MockClient([MockResponse::make([], 429, ['Retry-After' => '5']), MockResponse::make(['id' => 7])]);

    envoyerAuServiceEssai($client);

    Sleep::assertSequence([Sleep::for(8)->seconds()]);
});

test('un Retry-After sous forme de date est ignoré', function (): void {
    $client = new MockClient([
        MockResponse::make([], 429, ['Retry-After' => 'Wed, 21 Oct 2026 07:28:00 GMT']),
        MockResponse::make(['id' => 7]),
    ]);

    envoyerAuServiceEssai($client);

    Sleep::assertSequence([Sleep::for(100)->milliseconds()]);
});

test('en tâche, un 429 sans Retry-After attend la pause sur refus déclarée', function (): void {
    config(['appels_externes.services.essai.pause_refus_ms' => 60_000]);
    $client = new MockClient([MockResponse::make([], 429), MockResponse::make(['id' => 7])]);

    envoyerAuServiceEssai($client);

    $client->assertSentCount(2);
    Sleep::assertSequence([Sleep::for(60)->seconds()]);
});

test('la pause sur refus ne vaut que pour un 429', function (): void {
    config(['appels_externes.services.essai.pause_refus_ms' => 60_000]);
    $client = new MockClient([MockResponse::make([], 503), MockResponse::make(['id' => 7])]);

    envoyerAuServiceEssai($client);

    Sleep::assertSequence([Sleep::for(100)->milliseconds()]);
});

test('une limite de 2 par minute fait attendre le troisième appel jusqu\'à la fin de la fenêtre', function (): void {
    config(['appels_externes.services.essai.par_minute' => 2]);
    $client = new MockClient([
        MockResponse::make(['id' => 1]),
        MockResponse::make(['id' => 2]),
        MockResponse::make(['id' => 3]),
    ]);
    $envoisALaPause = null;
    Sleep::whenFakingSleep(function () use ($client, &$envoisALaPause): void {
        $envoisALaPause = count($client->getRecordedResponses());
    });

    envoyerAuServiceEssai($client);
    envoyerAuServiceEssai($client);
    envoyerAuServiceEssai($client);

    expect($envoisALaPause)->toBe(2);
    $client->assertSentCount(3);
    Sleep::assertSequence([Sleep::for(60)->seconds()]);
});

/** Requête web : la porte suivante lit une limite qui n'attend que `attente_web_max_s`. */
function enRequeteWeb(): void
{
    app()->instance(LimiteDebit::class, new LimiteDebit(enConsole: false));
    app()->forgetInstance(Porte::class);
    config(['appels_externes.attente_web_max_s' => 8]);
}

test('en requête web, une limite qui ne se libère pas dans l\'attente permise est une panne, sans envoi', function (): void {
    enRequeteWeb();
    config(['appels_externes.services.essai.par_minute' => 1]);
    $client = new MockClient([MockResponse::make(['id' => 1]), MockResponse::make(['id' => 2])]);

    envoyerAuServiceEssai($client);

    expect(fn () => envoyerAuServiceEssai($client))
        ->toThrow(function (EchecAppelExterne $echec): void {
            expect($echec->motif)->toBe('limite de débit atteinte')
                ->and($echec->estUnePanne())->toBeTrue();
        });
    $client->assertSentCount(1);
    Sleep::assertNeverSlept();
});

test('en requête web, une relance dont la pause dépasse l\'attente permise n\'est pas faite', function (): void {
    enRequeteWeb();
    $client = new MockClient([MockResponse::make([], 429, ['Retry-After' => '30']), MockResponse::make(['id' => 7])]);

    expect(fn () => envoyerAuServiceEssai($client))
        ->toThrow(fn (EchecAppelExterne $echec) => expect($echec->statut)->toBe(429));
    $client->assertSentCount(1);
    Sleep::assertNeverSlept();
});

test('en requête web, un 429 garde la pause doublée malgré la pause sur refus déclarée', function (): void {
    enRequeteWeb();
    config(['appels_externes.services.essai.pause_refus_ms' => 60_000]);
    $client = new MockClient([MockResponse::make([], 429), MockResponse::make(['id' => 7])]);

    envoyerAuServiceEssai($client);

    $client->assertSentCount(2);
    Sleep::assertSequence([Sleep::for(100)->milliseconds()]);
});

test('en requête web, une pause courte est prise et la limite attend dans l\'attente permise', function (): void {
    enRequeteWeb();
    $client = new MockClient([MockResponse::make([], 503), MockResponse::make(['id' => 7])]);

    expect(envoyerAuServiceEssai($client)->corps['id'])->toBe(7);
    Sleep::assertSequence([Sleep::for(100)->milliseconds()]);
});

test('une panne se distingue d\'un refus de la demande', function (?int $statut, bool $panne): void {
    expect((new EchecAppelExterne('essai', $statut, 'motif'))->estUnePanne())->toBe($panne);
})->with([
    'réseau' => [null, true],
    '429' => [429, true],
    '503' => [503, true],
    '400' => [400, false],
    '403' => [403, false],
    'réponse mal formée' => [200, false],
]);

test('deux appels sur le même connecteur passent chacun par la limite', function (): void {
    $client = new MockClient([MockResponse::make(['id' => 1]), MockResponse::make(['id' => 2])]);
    $connecteur = (new ServiceEssaiConnector)->withMockClient($client);
    $porte = app(Porte::class);

    $porte->envoyer('essai', $connecteur, new LireEssai, ['id']);
    $porte->envoyer('essai', $connecteur, new LireEssai, ['id']);

    expect(RateLimiter::attempts('appels-externes:essai'))->toBe(2);
    $client->assertSentCount(2);
});

test('un service non déclaré est refusé sans envoi', function (): void {
    $client = new MockClient([MockResponse::make(['id' => 1])]);

    expect(fn () => app(Porte::class)->envoyer('inconnu', (new ServiceEssaiConnector)->withMockClient($client), new LireEssai, ['id']))
        ->toThrow(LogicException::class);

    $client->assertNothingSent();
});

test('une requête déjà passée par la porte est refusée sans envoi', function (): void {
    $client = new MockClient([MockResponse::make(['id' => 1]), MockResponse::make(['id' => 2])]);
    $connecteur = (new ServiceEssaiConnector)->withMockClient($client);
    $requete = new LireEssai;
    $porte = app(Porte::class);

    $porte->envoyer('essai', $connecteur, $requete, ['id']);

    expect(fn () => $porte->envoyer('essai', $connecteur, $requete, ['id']))
        ->toThrow(LogicException::class);

    $client->assertSentCount(1);
});

test('un connecteur à cache envoie à chaque appel', function (): void {
    $client = new MockClient([MockResponse::make(['id' => 1]), MockResponse::make(['id' => 2])]);
    $connecteur = (new ServiceEssaiConnector)->withMockClient($client);
    $porte = app(Porte::class);

    $premiere = $porte->envoyer('essai', $connecteur, new LireEssai, ['id']);
    $seconde = $porte->envoyer('essai', $connecteur, new LireEssai, ['id']);

    expect($premiere->corps)->toBe(['id' => 1])
        ->and($seconde->corps)->toBe(['id' => 2]);
});

test('une requête à cache envoie à chaque appel', function (): void {
    $creer = fn (): LireEssai => new class extends LireEssai implements Cacheable
    {
        use HasCaching;

        public function resolveCacheDriver(): Driver
        {
            return new LaravelCacheDriver(app('cache')->store());
        }

        public function cacheExpiryInSeconds(): int
        {
            return 3600;
        }
    };
    $client = new MockClient([MockResponse::make(['id' => 1]), MockResponse::make(['id' => 2])]);
    $connecteur = (new ServiceEssaiConnector)->withMockClient($client);
    $porte = app(Porte::class);

    $premiere = $porte->envoyer('essai', $connecteur, $creer(), ['id']);
    $seconde = $porte->envoyer('essai', $connecteur, $creer(), ['id']);

    expect($premiere->corps)->toBe(['id' => 1])
        ->and($seconde->corps)->toBe(['id' => 2]);
});

test('un échec est levé et journalisé, jamais rendu comme une valeur', function (MockResponse $reponse, ?int $statut, string $motif): void {
    config(['appels_externes.services.essai.envois' => 1]);
    Log::spy();

    expect(fn () => envoyerAuServiceEssai(new MockClient([$reponse])))
        ->toThrow(function (EchecAppelExterne $echec) use ($statut, $motif): void {
            expect($echec->motif)->toBe($motif)
                ->and($echec->statut)->toBe($statut);
        });

    Log::shouldHaveReceived('warning')->once()->with('Appel externe en échec', [
        'service' => 'essai',
        'statut' => $statut,
        'motif' => $motif,
    ]);
})->with([
    'refusée' => fn (): array => [MockResponse::make([], 500), 500, 'refusée'],
    'mal formée' => fn (): array => [MockResponse::make(['autre' => 1]), 200, 'mal formée'],
    'réseau' => fn (): array => [coupureReseau(), null, 'réseau'],
]);

test('appels coupés dans l\'environnement, la porte refuse sans envoi ni compte', function (): void {
    config(['appels_externes.actifs' => false]);
    $client = new MockClient(reponsesReussies(1));

    expect(fn () => envoyerAuServiceEssai($client))
        ->toThrow(fn (EchecAppelExterne $echec) => expect($echec->motif)->toBe(LimiteDebit::MOTIF_APPELS_COUPES));
    $client->assertSentCount(0);
    expect(RateLimiter::attempts('appels-externes:essai'))->toBe(0);
});

test('la porte est unique dans un process', function (): void {
    expect(app(Porte::class))->toBe(app(Porte::class));
});

function envoyerAuService(string $service, MockClient $client): ReponseExterne
{
    return app(Porte::class)->envoyer($service, (new ServiceEssaiConnector)->withMockClient($client), new LireEssai, ['id']);
}

/** @return list<MockResponse> */
function reponsesReussies(int $nombre): array
{
    return array_map(fn (int $id): MockResponse => MockResponse::make(['id' => $id]), range(1, $nombre));
}

test('un appel ban attend quand des appels datagouv ont atteint la limite commune du frontal, la sienne non', function (): void {
    config(['appels_externes.frontaux.datagouv' => ['par_minute' => 2, 'espacement_ms' => 0]]);
    $client = new MockClient(reponsesReussies(3));

    envoyerAuService('datagouv', $client);
    envoyerAuService('datagouv', $client);
    envoyerAuService('ban', $client);

    $client->assertSentCount(3);
    Sleep::assertSequence([Sleep::for(60)->seconds()]);
    expect(RateLimiter::attempts('appels-externes:ban'))->toBe(1)
        ->and(RateLimiter::attempts('appels-externes:frontal:datagouv'))->toBe(1, 'fenêtre du frontal neuve après l\'attente');
});

test('un service sans frontal ne compte pas dans la limite commune', function (): void {
    config(['appels_externes.frontaux.datagouv.par_minute' => 1]);
    $client = new MockClient(reponsesReussies(2));

    envoyerAuService('datagouv', $client);
    envoyerAuService('essai', $client);

    Sleep::assertNeverSlept();
    expect(RateLimiter::attempts('appels-externes:frontal:datagouv'))->toBe(1);
});

test('en requête web, un frontal plein refuse l\'appel sans envoi et ne le compte nulle part', function (): void {
    enRequeteWeb();
    config(['appels_externes.frontaux.datagouv.par_minute' => 1]);
    $client = new MockClient(reponsesReussies(2));

    envoyerAuService('datagouv', $client);

    expect(fn () => envoyerAuService('ban', $client))
        ->toThrow(fn (EchecAppelExterne $echec) => expect($echec->motif)->toBe('limite de débit atteinte'));
    $client->assertSentCount(1);
    expect(RateLimiter::attempts('appels-externes:ban'))->toBe(0)
        ->and(RateLimiter::attempts('appels-externes:frontal:datagouv'))->toBe(1);
});

test('un service dont le frontal n\'est pas déclaré est refusé, sans envoi', function (): void {
    config(['appels_externes.services.essai.frontal' => 'inconnu']);
    $client = new MockClient(reponsesReussies(1));

    expect(fn () => envoyerAuServiceEssai($client))->toThrow(LogicException::class, 'Frontal non déclaré : inconnu');
    $client->assertSentCount(0);
});

test('deux appels du frontal en rafale sont séparés de l\'espacement déclaré, même de deux services', function (): void {
    config(['appels_externes.frontaux.datagouv.espacement_ms' => 200]);
    $client = new MockClient(reponsesReussies(2));

    envoyerAuService('annuaire', $client);
    envoyerAuService('ban', $client);

    $client->assertSentCount(2);
    Sleep::assertSequence([Sleep::for(200)->milliseconds()]);
});

test('deux appels d\'un service qui déclare un espacement sont séparés de ce délai', function (): void {
    config(['appels_externes.services.essai.espacement_ms' => 2000]);
    $client = new MockClient(reponsesReussies(2));

    envoyerAuServiceEssai($client);
    envoyerAuServiceEssai($client);

    $client->assertSentCount(2);
    Sleep::assertSequence([Sleep::for(2000)->milliseconds()]);
});

/**
 * Quota de l'INSEE : 30 appels par minute (#481). La limite par minute se compte par fenêtres
 * fixes : 30 appels en fin de fenêtre et 30 au début de la suivante partiraient en une seconde.
 */
test('la déclaration insee ne laisse jamais partir plus de son quota sur 60 secondes, à cheval sur deux fenêtres', function (): void {
    $parMinute = config('appels_externes.services.insee.par_minute');
    $envois = [];
    // Instant de la réponse : le MockClient résout la sienne avant que la limite n'attende.
    $envoyer = function () use (&$envois): void {
        $connecteur = (new ServiceEssaiConnector)->withMockClient(new MockClient([MockResponse::make(['id' => 1])]));
        $connecteur->middleware()->onResponse(function () use (&$envois): void {
            $envois[] = (int) now()->getPreciseTimestamp(3);
        });
        app(Porte::class)->envoyer('insee', $connecteur, new LireEssai, ['id']);
    };

    $envoyer();
    Carbon::setTestNow(now()->addSeconds(59));

    for ($appel = 1; $appel < 2 * $parMinute; $appel++) {
        $envoyer();
    }

    foreach (array_keys(array_slice($envois, $parMinute)) as $rang) {
        expect($envois[$rang + $parMinute] - $envois[$rang])->toBeGreaterThan(60_000, "envois {$rang} à ".($rang + $parMinute));
    }
});

test('un espacement déjà écoulé ne fait pas attendre', function (): void {
    config(['appels_externes.frontaux.datagouv.espacement_ms' => 200]);
    $client = new MockClient(reponsesReussies(2));

    envoyerAuService('annuaire', $client);
    Carbon::setTestNow(now()->addMilliseconds(250));
    envoyerAuService('annuaire', $client);

    Sleep::assertNeverSlept();
});
