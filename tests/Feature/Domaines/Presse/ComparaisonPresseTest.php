<?php

use App\Domaines\Commun\AppelsExternes\Annuaire\ChercherEntreprises;
use App\Domaines\Commun\Comparaison\Banc;
use App\Domaines\Commun\Comparaison\Rapport;
use App\Domaines\Presse\Comparaison\ComparaisonPresse;
use App\Models\MaNews;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

/**
 * Comparaison du SIREN de l'ancien code à celui que `SirenParLeNom` trouverait (ADR-011, ADR-017).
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
 * @param  array<string, mixed>  $champs
 */
function articleDeLAncienCode(string $cible, ?string $siren, array $champs = []): MaNews
{
    return MaNews::query()->create($champs + [
        'source' => 'latribune',
        'external_id' => 'ext-'.md5($cible),
        'url' => 'https://presse.test/'.md5($cible),
        'titre' => 'Rachat de '.$cible,
        'date_publication' => '2026-12-01',
        'fetched_at' => '2026-12-01 08:00:00',
        'is_relevant' => true,
        'claude_processed' => true,
        'cible' => $cible,
        'siren' => $siren,
        'siren_confidence' => $siren === null ? null : 75,
    ]);
}

/**
 * @param  array<string, string>  $siren  SIREN par nom de raison sociale
 */
function annuaireDeLaComparaisonRepond(array $siren): void
{
    MockClient::destroyGlobal();
    MockClient::global([
        ChercherEntreprises::class => function (PendingRequest $attente) use ($siren): MockResponse {
            $nom = (string) $attente->query()->get('q');

            return MockResponse::make(['results' => isset($siren[$nom])
                ? [['siren' => $siren[$nom], 'nom_raison_sociale' => strtoupper($nom), 'nom_complet' => strtoupper($nom), 'sigle' => null]]
                : []]);
        },
    ]);
}

function comparerLaPresse(int $echantillon = 10): Rapport
{
    return app(Banc::class)->comparer(app(ComparaisonPresse::class), $echantillon, 5);
}

test('l\'échantillon est pris parmi les articles pertinents déjà analysés, à cible nommée', function (): void {
    $retenu = articleDeLAncienCode('Boulangerie Olf', null);
    articleDeLAncienCode('Bruit', null, ['is_relevant' => false]);
    articleDeLAncienCode('Pas encore analysé', null, ['claude_processed' => false]);
    articleDeLAncienCode('', null);

    expect(app(ComparaisonPresse::class)->cles(10))->toBe([$retenu->id]);
});

test('l\'échantillon demandé borne la liste', function (): void {
    foreach (['Olf', 'Martin', 'Revu'] as $cible) {
        articleDeLAncienCode($cible, null);
    }

    expect(app(ComparaisonPresse::class)->cles(2))->toHaveCount(2);
});

test('le SIREN de l\'ancien code est comparé à celui de la règle du nom, écart par article', function (): void {
    articleDeLAncienCode('Boulangerie Olf', '552100554');
    articleDeLAncienCode('Café Martin', '111111111');
    articleDeLAncienCode('Atelier Revu', null);
    articleDeLAncienCode('Société Introuvable', '222222222');
    annuaireDeLaComparaisonRepond(['Boulangerie Olf' => '552100554', 'Café Martin' => '732829320', 'Atelier Revu' => '443061841']);

    $rapport = comparerLaPresse();
    $siren = $rapport->colonnes()['siren'];

    expect($rapport->clesEnErreur())->toBe(0)
        ->and($siren['identiques'])->toBe(1)
        ->and($siren['differents'])->toBe(3)
        ->and(array_column($siren['exemples'], 2))->toContain('732829320', '443061841', null);
});

test('la comparaison n\'écrit rien dans les articles', function (): void {
    $olf = articleDeLAncienCode('Boulangerie Olf', null);
    annuaireDeLaComparaisonRepond(['Boulangerie Olf' => '552100554']);

    comparerLaPresse();

    expect($olf->fresh()->only(['siren', 'siren_confidence', 'siren_essai_le']))->toBe(['siren' => null, 'siren_confidence' => null, 'siren_essai_le' => null]);
});

test('domaines:comparer connaît le domaine presse', function (): void {
    articleDeLAncienCode('Boulangerie Olf', '552100554');
    annuaireDeLaComparaisonRepond(['Boulangerie Olf' => '552100554']);

    expect(config('comparaison.domaines.presse'))->toBe(ComparaisonPresse::class)
        ->and(Artisan::call('domaines:comparer', ['domaine' => 'presse']))->toBe(0);
});
