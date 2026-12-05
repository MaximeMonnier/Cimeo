<?php

use App\Domaines\Commun\AppelsExternes\Claude\CreerLot;
use App\Domaines\Commun\AppelsExternes\Claude\LireLot;
use App\Domaines\Commun\AppelsExternes\Claude\LireResultats;
use App\Models\MaNews;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\Request;

/**
 * `presse:analyser` : analyse des articles par lots Claude, lot en échec repris au lieu d'être
 * neutralisé (R75, ADR-017).
 */
uses(RefreshDatabase::class);

const LOT_PRESSE_EN_COURS = 'msgbatch_presse_en_cours';
const LOT_PRESSE_SUIVANT = 'msgbatch_presse_suivant';
const RESULTATS_PRESSE = 'https://api.anthropic.com/v1/messages/batches/msgbatch_presse_en_cours/results';

beforeEach(function (): void {
    Date::setTestNow('2026-12-05 10:00:00');
    Sleep::fake(syncWithCarbon: true);
    Storage::fake('entreprises');
    config(['services.anthropic.key' => 'cle-de-test']);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * @param  array<string, mixed>  $champs
 */
function articleAAnalyser(string $titre, array $champs = []): MaNews
{
    return MaNews::query()->create($champs + [
        'source' => 'latribune',
        'external_id' => 'ext-'.md5($titre),
        'url' => 'https://presse.test/'.md5($titre),
        'titre' => $titre,
        'resume' => 'Résumé de '.$titre,
        'date_publication' => '2026-12-01',
        'fetched_at' => '2026-12-01 08:00:00',
    ]);
}

/**
 * @param  array<string, mixed>  $lu
 * @return array<string, mixed>
 */
function ligneAnalysee(MaNews $article, array $lu): array
{
    return [
        'custom_id' => (string) $article->id,
        'result' => ['type' => 'succeeded', 'message' => ['content' => [['type' => 'text', 'text' => (string) json_encode($lu)]]]],
    ];
}

/**
 * @return array<string, mixed>
 */
function ligneAnalyseEnErreur(MaNews $article): array
{
    return ['custom_id' => (string) $article->id, 'result' => ['type' => 'errored', 'error' => ['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'surchargé']]]];
}

/**
 * @return array<string, mixed>
 */
function analyseLue(): array
{
    return [
        'is_relevant' => true,
        'type_operation' => 'rachat',
        'montant_euros' => 2_500_000,
        'acheteur' => 'Groupe Martin',
        'cible' => 'Boulangerie Olf',
        'ville' => 'Lille',
        'secteur' => 'agroalimentaire',
        'is_pme' => true,
        'pays_acheteur' => 'France',
        'entreprises' => ['Groupe Martin', 'Boulangerie Olf'],
    ];
}

/**
 * L'API simulée : l'état du lot en cours, ses résultats, et le lot créé ensuite.
 *
 * @param  list<array<string, mixed>>  $lignes
 */
function claudeAnalyseRepond(array $lignes = [], string $statut = 'ended', int $statutLot = 200): MockClient
{
    MockClient::destroyGlobal();

    return MockClient::global([
        LireLot::class => MockResponse::make(
            ['id' => LOT_PRESSE_EN_COURS, 'processing_status' => $statut, 'results_url' => $statut === 'ended' ? RESULTATS_PRESSE : null],
            $statutLot,
        ),
        LireResultats::class => MockResponse::make(
            implode("\n", array_map(fn (array $ligne): string => (string) json_encode($ligne), $lignes))."\n",
            200,
            ['Content-Type' => 'application/binary'],
        ),
        CreerLot::class => MockResponse::make(['id' => LOT_PRESSE_SUIVANT, 'processing_status' => 'in_progress']),
    ]);
}

/**
 * @param  list<MaNews>  $articles
 */
function lotPresseEnCours(array $articles): void
{
    MaNews::query()->whereKey(array_map(fn (MaNews $article): int => $article->id, $articles))->update(['lot_claude' => LOT_PRESSE_EN_COURS]);
}

/**
 * @return list<string> les identifiants d'article du lot créé
 */
function articlesDuLotCree(MockClient $client): array
{
    $ids = [];

    $client->assertSent(function (Request $requete) use (&$ids): bool {
        if ($requete instanceof CreerLot) {
            $ids = array_column($requete->body()->all()['requests'], 'custom_id');
        }

        return $requete instanceof CreerLot;
    });

    return $ids;
}

test('un lot est créé pour les articles non analysés, les plus récents d\'abord, cent au plus', function (): void {
    foreach (range(1, 101) as $rang) {
        articleAAnalyser("Article {$rang}", ['date_publication' => '2026-11-01']);
    }
    $recent = articleAAnalyser('Article récent', ['date_publication' => '2026-12-04']);
    $analyse = articleAAnalyser('Déjà analysé', ['claude_processed' => true, 'date_publication' => '2026-12-04']);
    $abandonne = articleAAnalyser('Abandonné', ['analyse_essais' => 3, 'date_publication' => '2026-12-04']);
    $client = claudeAnalyseRepond();

    expect(Artisan::call('presse:analyser'))->toBe(0);

    $ids = articlesDuLotCree($client);

    expect($ids)->toHaveCount(100)
        ->and($ids[0])->toBe((string) $recent->id)
        ->and($ids)->not->toContain((string) $analyse->id)->not->toContain((string) $abandonne->id)
        ->and(MaNews::query()->where('lot_claude', LOT_PRESSE_SUIVANT)->count())->toBe(100)
        ->and($abandonne->fresh()->lot_claude)->toBeNull();

    $client->assertSent(function (Request $requete): bool {
        if (! $requete instanceof CreerLot) {
            return false;
        }

        $demande = $requete->body()->all()['requests'][0];

        return $demande['params']['model'] === 'claude-haiku-4-5-20251001'
            && str_contains($demande['params']['messages'][0]['content'], 'Article récent')
            && str_contains($demande['params']['messages'][0]['content'], 'Résumé de Article récent');
    });
});

test('le lot terminé écrit le résultat de chaque article, qui quitte son lot, puis un nouveau lot part', function (): void {
    $olf = articleAAnalyser('Rachat de la boulangerie Olf');
    $bruit = articleAAnalyser('Éditorial de la semaine');
    $suivant = articleAAnalyser('Un article plus récent');
    lotPresseEnCours([$olf, $bruit]);
    $client = claudeAnalyseRepond([
        ligneAnalysee($olf, analyseLue()),
        ligneAnalysee($bruit, ['is_relevant' => false, 'type_operation' => 'inconnu', 'montant_euros' => -5, 'entreprises' => []]),
    ]);

    expect(Artisan::call('presse:analyser'))->toBe(0);

    expect($olf->fresh()->only(['is_relevant', 'type_operation', 'montant_euros', 'acheteur', 'cible', 'ville', 'secteur', 'is_pme', 'pays_acheteur', 'entreprises_raw', 'claude_processed', 'lot_claude', 'analyse_essais']))->toBe([
        'is_relevant' => true,
        'type_operation' => 'rachat',
        'montant_euros' => 2_500_000,
        'acheteur' => 'Groupe Martin',
        'cible' => 'Boulangerie Olf',
        'ville' => 'Lille',
        'secteur' => 'agroalimentaire',
        'is_pme' => true,
        'pays_acheteur' => 'France',
        'entreprises_raw' => '["Groupe Martin","Boulangerie Olf"]',
        'claude_processed' => true,
        'lot_claude' => null,
        'analyse_essais' => 0,
    ])
        ->and($bruit->fresh()->only(['is_relevant', 'type_operation', 'montant_euros', 'entreprises_raw', 'claude_processed']))->toBe([
            'is_relevant' => false,
            'type_operation' => null,
            'montant_euros' => null,
            'entreprises_raw' => null,
            'claude_processed' => true,
        ])
        ->and(articlesDuLotCree($client))->toBe([(string) $suivant->id])
        ->and($suivant->fresh()->lot_claude)->toBe(LOT_PRESSE_SUIVANT);
});

test('un lot encore en cours ne change rien et n\'en ouvre pas un second', function (): void {
    $olf = articleAAnalyser('Rachat de la boulangerie Olf');
    articleAAnalyser('Un autre article');
    lotPresseEnCours([$olf]);
    $client = claudeAnalyseRepond([], 'in_progress');

    expect(Artisan::call('presse:analyser'))->toBe(0);

    $client->assertNotSent(CreerLot::class);
    expect($olf->fresh()->lot_claude)->toBe(LOT_PRESSE_EN_COURS)
        ->and($olf->fresh()->claude_processed)->toBeFalse()
        ->and(MaNews::query()->whereNotNull('lot_claude')->count())->toBe(1);
});

test('un résultat en échec n\'est pas neutralisé : l\'article garde ses champs et repart au passage suivant', function (): void {
    $olf = articleAAnalyser('Rachat de la boulangerie Olf', ['cible' => 'Olf', 'secteur' => 'retail']);
    lotPresseEnCours([$olf]);
    claudeAnalyseRepond([ligneAnalyseEnErreur($olf)]);

    expect(Artisan::call('presse:analyser'))->toBe(1);

    $apres = $olf->fresh();
    expect($apres->only(['claude_processed', 'is_relevant', 'cible', 'secteur', 'analyse_essais']))->toBe([
        'claude_processed' => false,
        'is_relevant' => false,
        'cible' => 'Olf',
        'secteur' => 'retail',
        'analyse_essais' => 1,
    ])
        // Repris dans le lot créé à la suite, sans attendre.
        ->and($apres->lot_claude)->toBe(LOT_PRESSE_SUIVANT);

    $client = claudeAnalyseRepond([ligneAnalysee($olf, analyseLue())]);
    MaNews::query()->whereKey($olf->id)->update(['lot_claude' => LOT_PRESSE_EN_COURS]);

    expect(Artisan::call('presse:analyser'))->toBe(0)
        ->and($olf->fresh()->claude_processed)->toBeTrue()
        ->and($olf->fresh()->cible)->toBe('Boulangerie Olf')
        ->and($olf->fresh()->analyse_essais)->toBe(1);
});

test('un résultat illisible, ou absent du lot, compte comme un échec, dont le motif est écrit', function (): void {
    Log::spy();
    $illisible = articleAAnalyser('Texte sans JSON');
    $sansPertinence = articleAAnalyser('JSON sans pertinence');
    $absent = articleAAnalyser('Sans ligne de résultat');
    lotPresseEnCours([$illisible, $sansPertinence, $absent]);
    claudeAnalyseRepond([
        ['custom_id' => (string) $illisible->id, 'result' => ['type' => 'succeeded', 'message' => ['content' => [['type' => 'text', 'text' => 'Désolé, je ne peux pas.']]]]],
        ligneAnalysee($sansPertinence, ['cible' => 'Olf']),
    ]);

    expect(Artisan::call('presse:analyser'))->toBe(1);

    expect(MaNews::query()->orderBy('id')->pluck('analyse_essais')->all())->toBe([1, 1, 1])
        ->and(MaNews::query()->where('claude_processed', true)->count())->toBe(0)
        ->and($sansPertinence->fresh()->cible)->toBeNull();
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $contexte): bool => $contexte['motif'] === "analyse de l'article en échec (réponse illisible)")->twice();
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $contexte): bool => $contexte['motif'] === "analyse de l'article en échec (aucun résultat)")->once();
});

test('un résultat entouré de balises markdown se lit', function (): void {
    $olf = articleAAnalyser('Rachat de la boulangerie Olf');
    lotPresseEnCours([$olf]);
    claudeAnalyseRepond([[
        'custom_id' => (string) $olf->id,
        'result' => ['type' => 'succeeded', 'message' => ['content' => [['type' => 'text', 'text' => "```json\n".json_encode(analyseLue())."\n```"]]]],
    ]]);

    Artisan::call('presse:analyser');

    expect($olf->fresh()->claude_processed)->toBeTrue()->and($olf->fresh()->cible)->toBe('Boulangerie Olf');
});

test('au troisième échec l\'article est abandonné et n\'est plus envoyé', function (): void {
    $olf = articleAAnalyser('Rachat de la boulangerie Olf', ['analyse_essais' => 2]);
    lotPresseEnCours([$olf]);
    $client = claudeAnalyseRepond([ligneAnalyseEnErreur($olf)]);

    expect(Artisan::call('presse:analyser'))->toBe(1)
        ->and(Artisan::output())->toContain('analyse abandonnée après 3 échecs : 1');

    $client->assertNotSent(CreerLot::class);
    expect($olf->fresh()->only(['analyse_essais', 'lot_claude', 'claude_processed']))->toBe(['analyse_essais' => 3, 'lot_claude' => null, 'claude_processed' => false]);
});

test('un lot inconnu de l\'API rend ses articles, essai compté', function (): void {
    $olf = articleAAnalyser('Rachat de la boulangerie Olf');
    lotPresseEnCours([$olf]);
    MockClient::destroyGlobal();
    MockClient::global([
        LireLot::class => MockResponse::make(['error' => ['type' => 'not_found_error']], 404),
        CreerLot::class => MockResponse::make(['id' => LOT_PRESSE_SUIVANT, 'processing_status' => 'in_progress']),
    ]);

    expect(Artisan::call('presse:analyser'))->toBe(1);

    expect($olf->fresh()->analyse_essais)->toBe(1)->and($olf->fresh()->lot_claude)->toBe(LOT_PRESSE_SUIVANT);
});

test('une panne de l\'API en relevant le lot sort en erreur et laisse l\'article dans son lot', function (): void {
    $olf = articleAAnalyser('Rachat de la boulangerie Olf');
    lotPresseEnCours([$olf]);
    claudeAnalyseRepond([], 'ended', 503);

    expect(Artisan::call('presse:analyser'))->toBe(1);

    expect($olf->fresh()->only(['lot_claude', 'analyse_essais']))->toBe(['lot_claude' => LOT_PRESSE_EN_COURS, 'analyse_essais' => 0]);
});
