<?php

use App\Models\Company;
use App\Models\HistoriqueTrancheEffectif;
use App\Models\SireneEntreprise;
use App\Models\TacheAvancement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;

/**
 * Tranche d'effectif de SIRENE écrite chez les entreprises et dans l'historique (ADR-015).
 */
uses(RefreshDatabase::class);

const TACHE_TRANCHES = 'effectifs:ecrire-tranches';
const SIREN_TRANCHE = '552100554';
const SIREN_TRANCHE_AUTRE = '732829320';
const FICHIER_TRANCHES = '2026-11-01 00:00:00';

beforeEach(function (): void {
    Date::setTestNow('2026-11-29 10:00:00');
});

/**
 * @param  array<string, mixed>  $remplace
 */
function uniteDuStock(string $siren, ?string $tranche, ?int $annee = 2024, array $remplace = []): SireneEntreprise
{
    return SireneEntreprise::query()->forceCreate($remplace + [
        'siren' => $siren,
        'tranche_effectif' => $tranche,
        'annee_effectif' => $annee,
        'est_employeur' => $tranche !== null && $tranche !== 'NN' && $tranche !== '00',
        'imported_at' => FICHIER_TRANCHES,
    ]);
}

function ecrireLesTranches(): int
{
    return Artisan::call(TACHE_TRANCHES);
}

test('une entreprise du stock reçoit sa tranche, son année et un effectif approché, datés du fichier', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_TRANCHE, 'effectifs' => 3, 'tranche_effectif' => null]);
    uniteDuStock(SIREN_TRANCHE, '12', 2024);

    expect(ecrireLesTranches())->toBe(0);

    $entreprise->refresh();

    expect($entreprise->tranche_effectif)->toBe('12')
        ->and($entreprise->annee_effectif)->toBe(2024)
        ->and($entreprise->effectifs)->toBe(35)
        ->and($entreprise->effectifs_source)->toBe('sirene')
        ->and($entreprise->effectifs_maj_le->toDateString())->toBe('2026-11-01')
        ->and(Artisan::all()[TACHE_TRANCHES]->bilan()->traites)->toBe(1);
});

test('« aucun salarié » et « non employeur » se distinguent par la tranche, tous deux à zéro salarié approché', function (): void {
    $zero = Company::factory()->create(['siren' => SIREN_TRANCHE, 'effectifs' => 9]);
    $nonEmployeur = Company::factory()->create(['siren' => SIREN_TRANCHE_AUTRE, 'effectifs' => 9]);
    uniteDuStock(SIREN_TRANCHE, '00');
    uniteDuStock(SIREN_TRANCHE_AUTRE, 'NN');

    ecrireLesTranches();

    expect($zero->refresh()->tranche_effectif)->toBe('00')
        ->and($zero->effectifs)->toBe(0)
        ->and($nonEmployeur->refresh()->tranche_effectif)->toBe('NN')
        ->and($nonEmployeur->effectifs)->toBe(0);
});

test('une tranche vide du stock s\'écrit vide', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_TRANCHE, 'tranche_effectif' => '12', 'annee_effectif' => 2023]);
    uniteDuStock(SIREN_TRANCHE, null, null);

    ecrireLesTranches();

    expect($entreprise->refresh()->tranche_effectif)->toBeNull()
        ->and($entreprise->annee_effectif)->toBeNull();
});

test('une entreprise absente du stock garde ses valeurs, et une unité du stock sans entreprise n\'en crée pas', function (): void {
    $absente = Company::factory()->create(['siren' => SIREN_TRANCHE, 'effectifs' => 50, 'tranche_effectif' => '21', 'annee_effectif' => 2022]);
    uniteDuStock(SIREN_TRANCHE_AUTRE, '12');

    ecrireLesTranches();

    $absente->refresh();

    expect([$absente->effectifs, $absente->tranche_effectif, $absente->annee_effectif, $absente->effectifs_source])->toBe([50, '21', 2022, null])
        ->and(Company::withTrashed()->count())->toBe(1);
});

test('une entreprise retirée est écrite comme les autres', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_TRANCHE]);
    $entreprise->delete();
    uniteDuStock(SIREN_TRANCHE, '03');

    ecrireLesTranches();

    expect(Company::withTrashed()->findOrFail($entreprise->id)->tranche_effectif)->toBe('03');
});

test('l\'historique est tenu pour le périmètre suivi seul : entreprises et employeurs du stock', function (): void {
    Company::factory()->create(['siren' => SIREN_TRANCHE]);
    uniteDuStock(SIREN_TRANCHE, 'NN');
    uniteDuStock(SIREN_TRANCHE_AUTRE, '11');
    uniteDuStock('100000009', 'NN');

    ecrireLesTranches();

    $lignes = HistoriqueTrancheEffectif::query()->orderBy('siren')->get();

    expect($lignes->pluck('siren')->all())->toBe([SIREN_TRANCHE, SIREN_TRANCHE_AUTRE])
        ->and($lignes->pluck('tranche_effectif')->all())->toBe(['NN', '11'])
        ->and($lignes->every(fn (HistoriqueTrancheEffectif $ligne): bool => $ligne->fin_le === null && $ligne->source === 'sirene' && $ligne->debut_le->toDateString() === '2026-11-01'))->toBeTrue();
});

test('une tranche changée ferme la ligne ouverte et en ouvre une', function (): void {
    uniteDuStock(SIREN_TRANCHE_AUTRE, '11');
    ecrireLesTranches();

    SireneEntreprise::query()->update(['tranche_effectif' => '12', 'annee_effectif' => 2025, 'imported_at' => '2026-12-01 00:00:00']);
    ecrireLesTranches();

    $lignes = HistoriqueTrancheEffectif::query()->orderBy('id')->get();

    expect($lignes)->toHaveCount(2)
        ->and([$lignes[0]->tranche_effectif, $lignes[0]->fin_le->toDateString()])->toBe(['11', '2026-12-01'])
        ->and([$lignes[1]->tranche_effectif, $lignes[1]->annee_effectif, $lignes[1]->fin_le])->toBe(['12', 2025, null]);
});

test('un nouveau fichier à la tranche inchangée n\'écrit rien dans l\'historique, mais date l\'entreprise', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_TRANCHE]);
    uniteDuStock(SIREN_TRANCHE, '12');
    ecrireLesTranches();

    SireneEntreprise::query()->update(['imported_at' => '2026-12-01 00:00:00']);
    ecrireLesTranches();

    expect(HistoriqueTrancheEffectif::query()->count())->toBe(1)
        ->and(HistoriqueTrancheEffectif::query()->sole()->fin_le)->toBeNull()
        ->and($entreprise->refresh()->effectifs_maj_le->toDateString())->toBe('2026-12-01');
});

test('le même fichier relancé n\'écrit rien', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_TRANCHE]);
    uniteDuStock(SIREN_TRANCHE, '12');
    ecrireLesTranches();
    $entreprise->refresh();
    $modifieeLe = $entreprise->updated_at;

    Date::setTestNow('2026-11-30 10:00:00');

    expect(ecrireLesTranches())->toBe(0)
        ->and(Artisan::all()[TACHE_TRANCHES]->bilan()->traites)->toBe(0)
        ->and($entreprise->refresh()->updated_at->equalTo($modifieeLe))->toBeTrue()
        ->and(TacheAvancement::query()->where('tache', TACHE_TRANCHES)->value('position'))->toBe(FICHIER_TRANCHES);
});

test('un passage refait en entier ne double ni l\'historique ni les dates', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_TRANCHE]);
    uniteDuStock(SIREN_TRANCHE, '12');
    ecrireLesTranches();
    $modifieeLe = $entreprise->refresh()->updated_at;

    Date::setTestNow('2026-11-30 10:00:00');
    Artisan::call(TACHE_TRANCHES, ['--depuis-le-debut' => true]);

    expect(HistoriqueTrancheEffectif::query()->count())->toBe(1)
        ->and($entreprise->refresh()->updated_at->equalTo($modifieeLe))->toBeTrue();
});

test('sans fichier SIRENE chargé, rien n\'est écrit ni compté en échec', function (): void {
    Company::factory()->create(['siren' => SIREN_TRANCHE]);

    expect(ecrireLesTranches())->toBe(0)
        ->and(Artisan::output())->toContain('Aucun fichier SIRENE chargé.')
        ->and(TacheAvancement::query()->count())->toBe(0);
});

test('toutes les entreprises d\'un même lot sont écrites', function (): void {
    foreach (['100000009', '100000017', '100000025'] as $siren) {
        Company::factory()->create(['siren' => $siren]);
        uniteDuStock($siren, '01');
    }

    ecrireLesTranches();

    expect(Company::query()->where('tranche_effectif', '01')->count())->toBe(3)
        ->and(HistoriqueTrancheEffectif::query()->count())->toBe(3);
});

test('la tâche déclare la chaîne dirigeants-comptes et aucune dépendance', function (): void {
    $tache = Artisan::all()[TACHE_TRANCHES];

    expect($tache->chaine())->toBe('dirigeants-comptes')
        ->and($tache->apres())->toBe([]);
});
