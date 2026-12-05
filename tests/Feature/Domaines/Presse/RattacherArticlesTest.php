<?php

use App\Domaines\Commun\AppelsExternes\Annuaire\ChercherEntreprises;
use App\Domaines\Commun\AppelsExternes\Claude\CreerLot;
use App\Models\MaNews;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

/**
 * `presse:rattacher` : le SIREN de la cible d'un article se cherche par son nom, une panne reprend au
 * passage suivant sans rien demander à Claude (R86, #521, ADR-017).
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
function articleACibler(string $cible, array $champs = []): MaNews
{
    return MaNews::query()->create($champs + [
        'source' => 'latribune',
        'external_id' => 'ext-'.md5($cible.json_encode($champs)),
        'url' => 'https://presse.test/'.md5($cible),
        'titre' => 'Rachat de '.$cible.' '.json_encode($champs),
        'date_publication' => '2026-12-01',
        'fetched_at' => '2026-12-01 08:00:00',
        'is_relevant' => true,
        'claude_processed' => true,
        'cible' => $cible,
    ]);
}

/**
 * L'annuaire simulé : les entreprises rendues par nom cherché ; un nom absent n'a aucun résultat.
 *
 * @param  array<string, string>  $siren  SIREN par nom de raison sociale
 * @return ArrayObject<int, array<string, mixed>> les recherches demandées, dans l'ordre
 */
function annuairePresseRepond(array $siren, int $statut = 200): ArrayObject
{
    $demandes = new ArrayObject;

    MockClient::destroyGlobal();
    MockClient::global([
        ChercherEntreprises::class => function (PendingRequest $attente) use ($siren, $statut, $demandes): MockResponse {
            $demandes->append($attente->query()->all());

            if ($statut !== 200) {
                return MockResponse::make('panne', $statut, ['Content-Type' => 'text/html']);
            }

            $nom = (string) $attente->query()->get('q');

            return MockResponse::make(['results' => isset($siren[$nom])
                ? [['siren' => $siren[$nom], 'nom_raison_sociale' => strtoupper($nom), 'nom_complet' => strtoupper($nom), 'sigle' => null]]
                : []]);
        },
        CreerLot::class => MockResponse::make(['id' => 'jamais'], 500),
    ]);

    return $demandes;
}

test('le SIREN trouvé par le nom de la cible s\'écrit avec sa confiance, l\'essai daté', function (): void {
    $olf = articleACibler('Boulangerie Olf', ['ville' => 'Nord']);
    $lille = articleACibler('Café Martin', ['ville' => 'Lille']);
    $demandes = annuairePresseRepond(['Boulangerie Olf' => '552100554', 'Café Martin' => '732829320']);

    expect(Artisan::call('presse:rattacher'))->toBe(0);

    expect($olf->fresh()->only(['siren', 'siren_confidence']))->toBe(['siren' => '552100554', 'siren_confidence' => 70])
        ->and($olf->fresh()->siren_resolved_at->toIso8601String())->toBe('2026-12-05T10:00:00+00:00')
        ->and($olf->fresh()->siren_essai_le->toIso8601String())->toBe('2026-12-05T10:00:00+00:00')
        ->and($lille->fresh()->siren)->toBe('732829320')
        // Le département se tire de la ville quand elle en nomme un, de rien d'autre.
        ->and(collect($demandes)->firstWhere('q', 'Boulangerie Olf'))->toMatchArray(['departement' => '59'])
        ->and(collect($demandes)->firstWhere('q', 'Café Martin'))->not->toHaveKey('departement');
});

test('une cible sans SIREN trouvé date l\'essai, et n\'est reprise qu\'après le délai d\'un nouvel essai', function (): void {
    $inconnue = articleACibler('Société Introuvable');
    $demandes = annuairePresseRepond([]);

    Artisan::call('presse:rattacher');

    expect($inconnue->fresh()->siren)->toBeNull()
        ->and($inconnue->fresh()->siren_essai_le->toIso8601String())->toBe('2026-12-05T10:00:00+00:00')
        ->and($demandes)->toHaveCount(1);

    Date::setTestNow('2026-12-20 10:00:00');
    Artisan::call('presse:rattacher');
    expect($demandes)->toHaveCount(1);

    Date::setTestNow('2027-01-05 10:00:00');
    Artisan::call('presse:rattacher');
    expect($demandes)->toHaveCount(2);
});

test('ne sont pas essayés : un article non pertinent, sans cible, ou déjà pourvu d\'un SIREN sûr', function (): void {
    articleACibler('Bruit', ['is_relevant' => false]);
    articleACibler('', ['titre' => 'Sans cible']);
    MaNews::query()->create(['source' => 's', 'external_id' => 'x', 'url' => 'u', 'titre' => 'Cible nulle', 'date_publication' => '2026-12-01', 'fetched_at' => '2026-12-01', 'is_relevant' => true, 'claude_processed' => true]);
    $sur = articleACibler('Boulangerie Olf', ['siren' => '552100554', 'siren_confidence' => 90]);
    $demandes = annuairePresseRepond(['Boulangerie Olf' => '999999999']);

    expect(Artisan::call('presse:rattacher'))->toBe(0)
        ->and($demandes)->toHaveCount(0)
        ->and($sur->fresh()->siren)->toBe('552100554');
});

test('un SIREN de l\'ancien code au seuil de confiance est revu une fois : changé, confirmé ou retiré', function (): void {
    $change = articleACibler('Boulangerie Olf', ['siren' => '111111111', 'siren_confidence' => 70]);
    $retire = articleACibler('Société Introuvable', ['siren' => '222222222', 'siren_confidence' => 70]);
    $sur = articleACibler('Café Martin', ['siren' => '333333333', 'siren_confidence' => 80]);
    $revu = articleACibler('Atelier Revu', ['siren' => '444444444', 'siren_confidence' => 70, 'siren_essai_le' => '2026-12-01 10:00:00']);
    $demandes = annuairePresseRepond(['Boulangerie Olf' => '552100554']);

    expect(Artisan::call('presse:rattacher'))->toBe(0);

    expect($change->fresh()->only(['siren', 'siren_confidence']))->toBe(['siren' => '552100554', 'siren_confidence' => 70])
        ->and($retire->fresh()->only(['siren', 'siren_confidence', 'siren_resolved_at']))->toBe(['siren' => null, 'siren_confidence' => null, 'siren_resolved_at' => null])
        ->and($retire->fresh()->siren_essai_le->toIso8601String())->toBe('2026-12-05T10:00:00+00:00')
        ->and($sur->fresh()->siren)->toBe('333333333')
        ->and($revu->fresh()->siren)->toBe('444444444')
        ->and($demandes)->toHaveCount(2)
        ->and(Artisan::output())->toContain('retirés : 1')->toContain('confirmés ou changés : 1');

    // Un SIREN revu n'est plus repris : l'essai est daté même quand la règle le confirme.
    Artisan::call('presse:rattacher');
    expect($demandes)->toHaveCount(2);
});

test('une panne arrête le passage sans dater les articles non essayés, qui reviennent ensuite sans appeler Claude', function (): void {
    articleACibler('Boulangerie Olf', ['date_publication' => '2026-12-04']);
    articleACibler('Café Martin', ['date_publication' => '2026-12-03']);
    articleACibler('Atelier Revu', ['date_publication' => '2026-12-02']);
    $demandes = annuairePresseRepond([], 503);

    expect(Artisan::call('presse:rattacher'))->toBe(1);

    $essais = fn (): array => MaNews::query()->orderBy('id')->pluck('siren_essai_le')->all();
    expect($essais())->toBe([null, null, null])
        ->and(collect($demandes)->pluck('q')->unique()->all())->toBe(['Boulangerie Olf']);

    annuairePresseRepond(['Boulangerie Olf' => '552100554', 'Café Martin' => '732829320', 'Atelier Revu' => '443061841']);

    expect(Artisan::call('presse:rattacher'))->toBe(0)
        ->and(MaNews::query()->orderBy('id')->pluck('siren')->all())->toBe(['552100554', '732829320', '443061841']);
    MockClient::getGlobal()?->assertNotSent(CreerLot::class);
});

test('la limite essaie d\'abord les articles les plus récemment publiés, l\'id en départage', function (): void {
    $ancien = articleACibler('Atelier Ancien', ['date_publication' => '2026-11-01']);
    $premier = articleACibler('Premier du jour', ['date_publication' => '2026-12-04']);
    $second = articleACibler('Second du jour', ['date_publication' => '2026-12-04']);
    $demandes = annuairePresseRepond([]);

    Artisan::call('presse:rattacher', ['--limite' => 2]);

    expect(collect($demandes)->pluck('q')->all())->toBe(['Second du jour', 'Premier du jour'])
        ->and($ancien->fresh()->siren_essai_le)->toBeNull();

    expect(Artisan::call('presse:rattacher', ['--limite' => 0]))->toBe(1);
});
