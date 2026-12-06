<?php

use App\Domaines\Presse\Regles\FluxDePresse;
use App\Models\MaNews;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

/**
 * `presse:relever` : les flux de presse se lisent par la porte, leurs articles s'écrivent dans
 * `ma_news` sans analyse (ADR-017, R76).
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    Date::setTestNow('2026-12-05 10:00:00');
    Sleep::fake(syncWithCarbon: true);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * @param  list<string>  $items
 */
function fluxRss(array $items): string
{
    return '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>Presse</title>'.implode('', $items).'</channel></rss>';
}

function articleRss(string $guid, string $titre, ?string $publie = 'Fri, 04 Dec 2026 09:30:00 +0100', string $lien = 'https://presse.test/article'): string
{
    return "<item><title>{$titre}</title><link>{$lien}</link><guid>{$guid}</guid>"
        .($publie === null ? '' : "<pubDate>{$publie}</pubDate>").'</item>';
}

/**
 * Les flux simulés, par source ; un flux absent de `$flux` est un flux vide, une valeur entière est
 * le statut d'une panne.
 *
 * @param  array<string, string|int>  $flux
 */
function fluxDePresseRepondent(array $flux): void
{
    $parAdresse = [];

    foreach (FluxDePresse::FLUX as $source => $adresse) {
        $parAdresse[$adresse] = $flux[$source] ?? fluxRss([]);
    }

    MockClient::destroyGlobal();
    MockClient::global([
        'https://*' => function (PendingRequest $attente) use ($parAdresse): MockResponse {
            $reponse = $parAdresse[$attente->getUrl()] ?? fluxRss([]);

            return is_int($reponse)
                ? MockResponse::make('panne', $reponse, ['Content-Type' => 'text/html'])
                : MockResponse::make($reponse, 200, ['Content-Type' => 'application/rss+xml; charset=UTF-8']);
        },
    ]);
}

function articleEnBase(string $titre, string $source = 'latribune', string $externalId = 'ancien-1'): MaNews
{
    return MaNews::query()->create([
        'source' => $source,
        'external_id' => $externalId,
        'url' => 'https://presse.test/ancien',
        'titre' => $titre,
        'date_publication' => '2026-11-01',
        'fetched_at' => '2026-11-01 08:00:00',
    ]);
}

test('un article nouveau s\'écrit avec la date de sa publication, sans analyse', function (): void {
    fluxDePresseRepondent(['latribune' => fluxRss([articleRss('lt-1', 'Rachat de la boulangerie Olf')])]);

    expect(Artisan::call('presse:relever'))->toBe(0);

    $article = MaNews::query()->sole();

    expect($article->only(['source', 'external_id', 'url', 'titre', 'is_relevant', 'claude_processed', 'analyse_essais', 'lot_claude', 'siren']))->toBe([
        'source' => 'latribune',
        'external_id' => 'lt-1',
        'url' => 'https://presse.test/article',
        'titre' => 'Rachat de la boulangerie Olf',
        'is_relevant' => false,
        'claude_processed' => false,
        'analyse_essais' => 0,
        'lot_claude' => null,
        'siren' => null,
    ])
        ->and($article->date_publication->toDateString())->toBe('2026-12-04')
        ->and($article->fetched_at->toIso8601String())->toBe('2026-12-05T10:00:00+00:00');
});

test('un titre déjà en base n\'entre pas, quelle que soit sa casse, ses accents ou sa ponctuation', function (): void {
    articleEnBase('Rachat de l\'entreprise Café Olf : « enfin » !');
    fluxDePresseRepondent([
        'google_news_ma' => fluxRss([
            articleRss('g-1', 'RACHAT DE L’ENTREPRISE CAFE OLF - enfin', lien: 'https://presse.test/a'),
            articleRss('g-2', 'Fusion de deux groupes', lien: 'https://presse.test/b'),
            articleRss('g-3', 'fusion de deux  groupes !', lien: 'https://presse.test/c'),
        ]),
        'maddyness' => fluxRss([articleRss('m-1', 'Fusion de deux groupes', lien: 'https://presse.test/d')]),
    ]);

    Artisan::call('presse:relever');

    expect(MaNews::query()->orderBy('id')->pluck('titre')->all())->toBe([
        'Rachat de l\'entreprise Café Olf : « enfin » !',
        'Fusion de deux groupes',
    ])
        ->and(Artisan::output())->toContain('titres déjà en base, écartés : 3')->toContain('articles ajoutés : 1');
});

test('un article publié il y a plus d\'un an entre, avec la date de sa publication', function (): void {
    fluxDePresseRepondent(['latribune' => fluxRss([articleRss('lt-9', 'Cession ancienne', 'Mon, 03 Mar 2025 09:00:00 +0000')])]);

    Artisan::call('presse:relever');

    expect(MaNews::query()->sole()->date_publication->toDateString())->toBe('2025-03-03')
        ->and(Artisan::output())->toContain('plus d\'un an après leur publication : 1');
});

test('un flux en échec est compté, les autres flux sont lus, la tâche sort en erreur', function (): void {
    fluxDePresseRepondent([
        'latribune' => 503,
        'maddyness' => fluxRss([articleRss('m-1', 'Levée de fonds', lien: 'https://presse.test/m')]),
        'google_news_opa' => '<html>pas un flux</html>',
    ]);

    expect(Artisan::call('presse:relever'))->toBe(1)
        ->and(MaNews::query()->pluck('source')->all())->toBe(['maddyness']);
});

test('un article déjà connu se met à jour sans perdre son analyse', function (): void {
    $article = articleEnBase('Ancien titre', 'latribune', 'lt-1');
    $article->update(['is_relevant' => true, 'claude_processed' => true, 'cible' => 'Olf', 'siren' => '552100554', 'analyse_essais' => 1]);
    fluxDePresseRepondent(['latribune' => fluxRss([articleRss('lt-1', 'Titre corrigé')])]);

    Artisan::call('presse:relever');

    expect(MaNews::query()->count())->toBe(1)
        ->and($article->fresh()->only(['titre', 'is_relevant', 'claude_processed', 'cible', 'siren', 'analyse_essais']))->toBe([
            'titre' => 'Titre corrigé',
            'is_relevant' => true,
            'claude_processed' => true,
            'cible' => 'Olf',
            'siren' => '552100554',
            'analyse_essais' => 1,
        ]);
});

test('une entrée sans lien est écartée, un identifiant trop long se garde par son empreinte', function (): void {
    $long = str_repeat('x', 300);
    fluxDePresseRepondent(['latribune' => fluxRss([
        '<item><title>Sans lien</title><guid>g-0</guid></item>',
        articleRss($long, 'Identifiant très long'),
    ])]);

    Artisan::call('presse:relever');
    Artisan::call('presse:relever');

    expect(MaNews::query()->pluck('external_id')->all())->toBe([md5($long)])
        ->and(Artisan::output())->toContain('articles déjà connus, mis à jour : 1');
});

test('un article déjà connu garde sa date, et un vieil article qui reste dans le flux n\'est pas recompté', function (): void {
    $sansDate = articleEnBase('Ancien titre', 'latribune', 'lt-1');
    $sansDate->update(['date_publication' => '2025-03-03']);
    $ancien = articleEnBase('Vieille cession', 'latribune', 'lt-2');
    $ancien->update(['date_publication' => '2025-03-03']);
    fluxDePresseRepondent(['latribune' => fluxRss([
        articleRss('lt-1', 'Ancien titre', null, lien: 'https://presse.test/a'),
        articleRss('lt-2', 'Vieille cession', 'Mon, 03 Mar 2025 09:00:00 +0000', lien: 'https://presse.test/b'),
    ])]);

    Artisan::call('presse:relever');

    expect($sansDate->fresh()->date_publication->toDateString())->toBe('2025-03-03')
        ->and($ancien->fresh()->date_publication->toDateString())->toBe('2025-03-03')
        ->and(Artisan::output())->toContain('articles déjà connus, mis à jour : 2')->toContain('plus d\'un an après leur publication : 0');
});
