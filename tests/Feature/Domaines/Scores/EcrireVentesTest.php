<?php

use App\Domaines\Scores\Ecriture\Ventes;
use App\Domaines\Scores\Taches\EcrireVentes;
use App\Models\BodaccAnnouncement;
use App\Models\BodaccScan;
use App\Models\MaNews;
use App\Models\TacheAvancement;
use App\Models\Vente;
use App\Support\CacheKeys;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

/*
 * `scores:ecrire-ventes` écrit une ligne par preuve publiée (ADR-016) et peut être rejouée sans doubler.
 */
uses(RefreshDatabase::class);

const TACHE_VENTES = 'scores:ecrire-ventes';
const SIREN_PRESSE = '552100554';
const SIREN_TRIBUNAL = '732829320';
const SIREN_FONDS = '853096303';
const SIREN_ACQUEREUR = '442896270';

function article(string $siren, string $operation, string $jour, bool $pertinent = true): MaNews
{
    static $numero = 0;

    return MaNews::query()->forceCreate([
        'source' => 'test', 'external_id' => 'article-'.++$numero, 'url' => 'https://exemple.test/'.$numero, 'titre' => 'Article',
        'date_publication' => $jour, 'type_operation' => $operation, 'is_relevant' => $pertinent, 'siren' => $siren,
    ]);
}

function jugement(string $siren, string $nature, string $jour, string $contenu = ''): BodaccAnnouncement
{
    return BodaccAnnouncement::factory()->collective()->create([
        'company_id' => null, 'siren' => $siren, 'nature_jugement' => $nature, 'date' => $jour, 'content' => $contenu !== '' ? $contenu : $nature,
    ]);
}

/**
 * @param  array<string, mixed>  $remplace
 */
function cessionDeFonds(string $cedant, string $jour, array $remplace = []): BodaccScan
{
    return BodaccScan::factory()->create($remplace + [
        'scan_year' => (int) substr($jour, 0, 4), 'siren' => SIREN_ACQUEREUR, 'type_annonce' => 'cession_fonds', 'sous_type' => 'annonce',
        'categorie_vente' => 'Vente', 'date_publication' => $jour,
        'bodacc_raw' => ['fields' => ['listeprecedentproprietaire' => json_encode(['personne' => ['numeroImmatriculation' => ['numeroIdentification' => $cedant]]])]],
    ]);
}

function radiation(string $siren, string $jour): BodaccScan
{
    return BodaccScan::factory()->create(['scan_year' => (int) substr($jour, 0, 4), 'siren' => $siren, 'type_annonce' => 'radiation', 'date_publication' => $jour]);
}

function ecrireLesVentes(): int
{
    return Artisan::call(TACHE_VENTES);
}

/** @return list<array{string, string, string}> siren, preuve, date de chaque vente, triées */
function ventesEcrites(): array
{
    return Vente::query()->orderBy('siren')->orderBy('preuve')->get()
        ->map(fn (Vente $vente): array => [$vente->siren, $vente->preuve, $vente->vendue_le->toDateString()])
        ->all();
}

test('la presse écrit une vente aux quatre opérations, pour un article pertinent seulement', function (): void {
    article(SIREN_PRESSE, 'rachat', '2025-01-10');
    article(SIREN_PRESSE, 'prise_participation', '2025-02-10');
    article('111111111', 'acquisition', '2025-03-10', pertinent: false);
    article('222222222', 'reprise', '2025-04-10');
    article('333333333', 'cession', '2025-05-10');

    expect(ecrireLesVentes())->toBe(0)
        ->and(ventesEcrites())->toBe([
            ['222222222', 'presse', '2025-04-10'],
            ['333333333', 'presse', '2025-05-10'],
            [SIREN_PRESSE, 'presse', '2025-01-10'],
        ]);
});

test('un jugement qui arrête un plan de cession écrit une vente à sa date de parution', function (): void {
    jugement(SIREN_TRIBUNAL, 'Jugement arrêtant un plan de cession', '2025-03-10');
    jugement(SIREN_TRIBUNAL, 'Jugement modifiant le plan de cession', '2025-04-10');

    ecrireLesVentes();

    expect(ventesEcrites())->toBe([[SIREN_TRIBUNAL, 'tribunal', '2025-03-10']]);
});

test('la résolution du plan de cession annule la vente, même publiée après son écriture', function (): void {
    jugement(SIREN_TRIBUNAL, 'Jugement arrêtant un plan de cession', '2025-03-10');
    ecrireLesVentes();

    expect(Vente::query()->count())->toBe(1);

    jugement(SIREN_TRIBUNAL, 'Jugement prononçant la résolution du plan de cession', '2025-09-01');
    ecrireLesVentes();

    expect(Vente::query()->count())->toBe(0);
});

test('le cédant est lu dans le précédent propriétaire, pas dans le SIREN de l\'annonce', function (): void {
    cessionDeFonds('853 096 303', '2025-03-10');
    radiation(SIREN_FONDS, '2025-04-01');

    ecrireLesVentes();

    expect(ventesEcrites())->toBe([[SIREN_FONDS, 'fonds', '2025-03-10']]);
});

test('une vente de fonds sans radiation du cédant, ou suivie d\'un apport, n\'est pas comptée', function (): void {
    cessionDeFonds(SIREN_FONDS, '2025-03-10');
    cessionDeFonds('111111111', '2025-03-10', ['categorie_vente' => 'Apport en société']);
    radiation('111111111', '2025-04-01');
    radiation(SIREN_FONDS, '2025-02-01');

    ecrireLesVentes();

    expect(Vente::query()->count())->toBe(0);
});

test('une radiation parue après la vente de fonds la fait compter au passage suivant', function (): void {
    cessionDeFonds(SIREN_FONDS, '2025-03-10');
    ecrireLesVentes();

    radiation(SIREN_FONDS, '2025-06-01');
    ecrireLesVentes();

    expect(ventesEcrites())->toBe([[SIREN_FONDS, 'fonds', '2025-03-10']]);
});

test('rejouée, l\'écriture ne double aucune ligne et efface sa position', function (): void {
    article(SIREN_PRESSE, 'rachat', '2025-01-10');
    jugement(SIREN_TRIBUNAL, 'Jugement arrêtant un plan de cession', '2025-03-10');
    cessionDeFonds(SIREN_FONDS, '2025-03-10');
    radiation(SIREN_FONDS, '2025-04-01');

    ecrireLesVentes();
    $premiere = ventesEcrites();
    ecrireLesVentes();

    expect(Vente::query()->count())->toBe(3)
        ->and(ventesEcrites())->toBe($premiere)
        ->and(TacheAvancement::query()->where('tache', TACHE_VENTES)->value('position'))->toBeNull();
});

test('une écriture interrompue reprend à sa phase, sans relire les précédentes', function (): void {
    article(SIREN_PRESSE, 'rachat', '2025-01-10');
    jugement(SIREN_TRIBUNAL, 'Jugement arrêtant un plan de cession', '2025-03-10');
    cessionDeFonds(SIREN_FONDS, '2025-03-10');
    radiation(SIREN_FONDS, '2025-04-01');
    TacheAvancement::query()->create(['tache' => TACHE_VENTES, 'position' => 'tribunal:0']);

    ecrireLesVentes();

    expect(ventesEcrites())->toBe([[SIREN_TRIBUNAL, 'tribunal', '2025-03-10'], [SIREN_FONDS, 'fonds', '2025-03-10']]);
});

test('seule une écriture qui change des ventes change la génération des scores', function (): void {
    $avant = CacheKeys::generationScores();

    ecrireLesVentes();
    expect(CacheKeys::generationScores())->toBe($avant);

    article(SIREN_PRESSE, 'rachat', '2025-01-10');
    ecrireLesVentes();
    expect(CacheKeys::generationScores())->toBe($avant + 1);

    ecrireLesVentes();
    expect(CacheKeys::generationScores())->toBe($avant + 1);
});

test('un lot qui change des ventes change la génération dès ce lot, sans attendre la fin du passage', function (): void {
    article(SIREN_PRESSE, 'rachat', '2025-01-10');
    $avant = CacheKeys::generationScores();

    Ventes::ecrire(Vente::PRESSE, Ventes::requete(Vente::PRESSE)->get());

    expect(CacheKeys::generationScores())->toBe($avant + 1);
});

test('une vente qui ne se prouve plus est retirée, les autres restent', function (): void {
    $retiree = article(SIREN_PRESSE, 'rachat', '2025-01-10');
    article('222222222', 'reprise', '2025-04-10');
    $changee = article('333333333', 'cession', '2025-05-10');
    ecrireLesVentes();

    $retiree->forceFill(['is_relevant' => false])->save();
    $changee->forceFill(['siren' => '444444444'])->save();
    ecrireLesVentes();

    expect(ventesEcrites())->toBe([
        ['222222222', 'presse', '2025-04-10'],
        ['444444444', 'presse', '2025-05-10'],
    ]);
});

test('la tâche est hors de la chaîne de nuit', function (): void {
    expect(resolve(EcrireVentes::class)->chaine())->toBeNull();
});
