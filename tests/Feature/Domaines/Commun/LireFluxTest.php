<?php

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Flux\FluxIllisible;
use App\Domaines\Commun\AppelsExternes\Flux\LireFlux;
use App\Domaines\Commun\AppelsExternes\Porte;
use Illuminate\Support\Carbon;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

const ADRESSE_FLUX = 'https://presse.test/rss/entreprises.xml';

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-04 10:00:00');
    Sleep::fake(syncWithCarbon: true);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

function fluxRepond(string $corps, int $statut = 200, string $type = 'application/rss+xml; charset=UTF-8'): MockClient
{
    MockClient::destroyGlobal();

    return MockClient::global([LireFlux::class => MockResponse::make($corps, $statut, ['Content-Type' => $type])]);
}

/**
 * @return array{0: list<array<string, mixed>>, 1: int} les entrées lues et le nombre d'entrées écartées
 */
function entreesDuFlux(): array
{
    $illisibles = -1;
    $entrees = LireFlux::entrees(app(Porte::class), ADRESSE_FLUX, $illisibles);

    return [$entrees, $illisibles];
}

function rss(string $items): string
{
    return '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0" xmlns:dc="http://purl.org/dc/elements/1.1/">'
        .'<channel><title>Presse</title>'.$items.'</channel></rss>';
}

test('un flux RSS se lit entrée par entrée, résumé sans balises', function (): void {
    $client = fluxRepond(rss(
        '<item><title>Liquidation de la boulangerie Olf</title><link>https://presse.test/olf</link>'
        .'<guid isPermaLink="false">olf-123</guid>'
        .'<description><![CDATA[<p>Le tribunal a ouvert une <b>liquidation</b> &amp; fixé la date.</p>]]></description>'
        .'<pubDate>Fri, 04 Dec 2026 09:30:00 +0100</pubDate></item>'
        .'<item><title>Reprise de la SARL Acamas</title><link>https://presse.test/acamas</link>'
        .'<dc:date>2026-12-03T18:00:00Z</dc:date></item>',
    ));

    [$entrees, $illisibles] = entreesDuFlux();

    expect($illisibles)->toBe(0)
        ->and($entrees)->toHaveCount(2)
        ->and($entrees[0]['id'])->toBe('olf-123')
        ->and($entrees[0]['lien'])->toBe('https://presse.test/olf')
        ->and($entrees[0]['titre'])->toBe('Liquidation de la boulangerie Olf')
        ->and($entrees[0]['resume'])->toBe('Le tribunal a ouvert une liquidation & fixé la date.')
        ->and($entrees[0]['publie_le']->toIso8601String())->toBe('2026-12-04T08:30:00+00:00')
        ->and($entrees[1]['id'])->toBe('https://presse.test/acamas')
        ->and($entrees[1]['resume'])->toBeNull()
        ->and($entrees[1]['publie_le']->toIso8601String())->toBe('2026-12-03T18:00:00+00:00');
    $client->assertSent(fn ($requete): bool => $requete->resolveEndpoint() === ADRESSE_FLUX);
});

test('un flux Atom se lit comme un RSS, lien « alternate » et résumé XHTML compris', function (): void {
    fluxRepond(
        '<?xml version="1.0" encoding="UTF-8"?><feed xmlns="http://www.w3.org/2005/Atom"><title>Annonces</title>'
        .'<entry><id>tag:annonces.test,2026:42</id><title type="html">&lt;b&gt;Fonds&lt;/b&gt; de commerce &amp;amp; murs à Lille</title>'
        .'<link rel="self" href="https://annonces.test/self/42"/><link rel="alternate" href="https://annonces.test/42"/>'
        .'<summary type="xhtml"><div xmlns="http://www.w3.org/1999/xhtml"><p>Bar &amp; brasserie</p></div></summary>'
        .'<published>2026-12-02T08:00:00+01:00</published><updated>2026-12-03T08:00:00Z</updated></entry>'
        .'<entry><id>tag:annonces.test,2026:43</id><title>Local commercial</title>'
        .'<content type="html">&lt;p&gt;Rue du Port&lt;/p&gt;</content><updated>2026-12-03T08:00:00Z</updated></entry></feed>',
        type: 'application/atom+xml',
    );

    [$entrees, $illisibles] = entreesDuFlux();

    expect($illisibles)->toBe(0)
        ->and($entrees)->toHaveCount(2)
        ->and($entrees[0]['id'])->toBe('tag:annonces.test,2026:42')
        ->and($entrees[0]['lien'])->toBe('https://annonces.test/42')
        ->and($entrees[0]['titre'])->toBe('Fonds de commerce & murs à Lille')
        ->and($entrees[0]['resume'])->toBe('Bar & brasserie')
        ->and($entrees[0]['publie_le']->toIso8601String())->toBe('2026-12-02T07:00:00+00:00')
        ->and($entrees[1]['lien'])->toBeNull()
        ->and($entrees[1]['resume'])->toBe('Rue du Port')
        ->and($entrees[1]['publie_le']->toIso8601String())->toBe('2026-12-03T08:00:00+00:00');
});

test('une entrée sans titre ni lien est comptée illisible, sans être rendue ; une date illisible vaut null', function (): void {
    fluxRepond(rss(
        '<item><description>Rien à lire</description></item>'
        .'<item><title>Entrée datée de travers</title><pubDate>pas une date ?</pubDate></item>'
        .'<item><link>https://presse.test/sans-titre</link></item>',
    ));

    [$entrees, $illisibles] = entreesDuFlux();

    expect($illisibles)->toBe(1)
        ->and(array_column($entrees, 'id'))->toBe(['Entrée datée de travers', 'https://presse.test/sans-titre'])
        ->and($entrees[0]['publie_le'])->toBeNull()
        ->and($entrees[1]['titre'])->toBeNull();
});

function corpsRssCdata(): string
{
    return rss('<item><title>Reprise</title><link><![CDATA[https://presse.test/a?b=1&c=2]]></link>'
        .'<guid><![CDATA[https://presse.test/a?b=1&c=2#guid]]></guid></item>');
}

test('une esperluette isolée ne rend pas le flux illisible, et un titre perd ses balises', function (): void {
    fluxRepond(rss(
        '<item><title><![CDATA[<b>Reprise</b> de AT&T France]]></title><link>https://presse.test/att?a=1&b=2</link>'
        .'<description>Salon R&D &amp; innovation</description></item>',
    ));

    [$entrees, $illisibles] = entreesDuFlux();

    expect($illisibles)->toBe(0)
        ->and($entrees)->toHaveCount(1)
        ->and($entrees[0]['titre'])->toBe('Reprise de AT&T France')
        ->and($entrees[0]['lien'])->toBe('https://presse.test/att?a=1&b=2')
        ->and($entrees[0]['resume'])->toBe('Salon R&D & innovation');
});

test('un lien et un identifiant en CDATA gardent leurs esperluettes légales', function (): void {
    fluxRepond(corpsRssCdata());

    [$entrees] = entreesDuFlux();

    expect($entrees[0]['lien'])->toBe('https://presse.test/a?b=1&c=2')
        ->and($entrees[0]['id'])->toBe('https://presse.test/a?b=1&c=2#guid');
});

test('un flux sans entrée est une liste vide, pas une erreur', function (): void {
    fluxRepond(rss(''));

    expect(entreesDuFlux())->toBe([[], 0]);
});

test('une réponse réussie qui n\'est ni un RSS ni un Atom est illisible, jamais une liste vide', function (string $corps, string $type): void {
    fluxRepond($corps, type: $type);

    expect(fn () => entreesDuFlux())->toThrow(FluxIllisible::class);
})->with([
    'page HTML' => ['<?xml version="1.0"?><html><body>Maintenance</body></html>', 'text/xml'],
    'XML tronqué' => ['<?xml version="1.0"?><rss version="2.0"><channel><item><title>Coupé', 'application/rss+xml'],
    'RSS sans channel' => ['<rss version="2.0"></rss>', 'application/xml'],
    'feed hors espace Atom' => ['<feed><entry><title>Ancien format</title></entry></feed>', 'application/xml'],
    'plan de site' => ['<urlset><url><loc>https://presse.test/</loc></url></urlset>', 'application/xml'],
]);

test('une panne ou un refus lève une EchecAppelExterne du service flux, un type inattendu aussi', function (MockClient $client, ?int $statut, string $motif): void {
    expect(fn () => entreesDuFlux())->toThrow(function (EchecAppelExterne $echec) use ($statut, $motif): void {
        expect($echec->service)->toBe('flux')
            ->and($echec->statut)->toBe($statut)
            ->and($echec->motif)->toBe($motif);
    });
})->with([
    'panne persistante' => fn (): array => [fluxRepond('panne', 503), 503, 'refusée'],
    'flux introuvable' => fn (): array => [fluxRepond('absent', 404), 404, 'refusée'],
    'page de blocage' => fn (): array => [fluxRepond('<html></html>', 200, 'text/html'), 200, 'type non accepté'],
    'corps vide' => fn (): array => [fluxRepond("  \n"), 200, 'vide'],
]);

test('un 503 puis un flux valide est relancé', function (): void {
    MockClient::destroyGlobal();
    $client = MockClient::global([
        MockResponse::make('panne', 503),
        MockResponse::make(rss('<item><title>Reprise</title></item>'), 200, ['Content-Type' => 'application/rss+xml']),
    ]);

    [$entrees] = entreesDuFlux();

    expect($entrees)->toHaveCount(1);
    $client->assertSentCount(2);
});
