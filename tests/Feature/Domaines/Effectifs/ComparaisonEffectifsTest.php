<?php

use App\Domaines\Commun\Comparaison\Banc;
use App\Domaines\Commun\Comparaison\Rapport;
use App\Domaines\Effectifs\Comparaison\ComparaisonEffectifs;
use App\Models\Company;
use App\Models\HistoriqueTrancheEffectif;
use App\Models\SireneEntreprise;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;

/**
 * Comparaison de la tranche et de l'effectif approché de l'ancien code à ceux du stock SIRENE (ADR-015).
 */
uses(RefreshDatabase::class);

const SIREN_COMPARE_EFFECTIFS = '552100554';
const SIREN_COMPARE_EFFECTIFS_DEUX = '732829320';

beforeEach(function (): void {
    Date::setTestNow('2026-11-29 10:00:00');
});

function cibleAuxEffectifsAnciens(string $siren = SIREN_COMPARE_EFFECTIFS, int $effectifs = 40): Company
{
    return Company::factory()->create(['siren' => $siren, 'is_target' => true, 'effectifs' => $effectifs, 'tranche_effectif' => null]);
}

function unDuStockEffectifs(string $siren = SIREN_COMPARE_EFFECTIFS, ?string $tranche = '12'): SireneEntreprise
{
    return SireneEntreprise::query()->forceCreate([
        'siren' => $siren,
        'tranche_effectif' => $tranche,
        'annee_effectif' => 2024,
        'est_employeur' => true,
        'imported_at' => '2026-11-01 00:00:00',
    ]);
}

function comparerLesEffectifs(int $echantillon = 10): Rapport
{
    return app(Banc::class)->comparer(app(ComparaisonEffectifs::class), $echantillon, 5);
}

test('l\'échantillon est pris parmi les cibles présentes dans le stock SIRENE', function (): void {
    $retenue = cibleAuxEffectifsAnciens(SIREN_COMPARE_EFFECTIFS);
    unDuStockEffectifs(SIREN_COMPARE_EFFECTIFS);
    cibleAuxEffectifsAnciens(SIREN_COMPARE_EFFECTIFS_DEUX);
    $nonCible = cibleAuxEffectifsAnciens('100000009');
    $nonCible->update(['is_target' => false]);
    unDuStockEffectifs('100000009');

    expect(app(ComparaisonEffectifs::class)->cles(10))->toBe([$retenue->id]);
});

test('l\'échantillon demandé borne la liste', function (): void {
    foreach ([SIREN_COMPARE_EFFECTIFS, SIREN_COMPARE_EFFECTIFS_DEUX, '100000009'] as $siren) {
        cibleAuxEffectifsAnciens($siren);
        unDuStockEffectifs($siren);
    }

    expect(app(ComparaisonEffectifs::class)->cles(2))->toHaveCount(2);
});

test('la tranche et l\'effectif de l\'ancien code sont comparés à ceux du stock, écart par colonne', function (): void {
    cibleAuxEffectifsAnciens(effectifs: 40);
    unDuStockEffectifs(tranche: '12');

    $colonnes = comparerLesEffectifs()->colonnes();

    expect($colonnes['tranche_effectif'])->toMatchArray(['differents' => 1])
        ->and($colonnes['tranche_effectif']['exemples'][0][1])->toBeNull()
        ->and($colonnes['tranche_effectif']['exemples'][0][2])->toBe('12')
        ->and($colonnes['effectifs'])->toMatchArray(['differents' => 1])
        ->and($colonnes['effectifs']['exemples'][0][1])->toBe('40')
        ->and($colonnes['effectifs']['exemples'][0][2])->toBe('35');
});

test('un effectif déjà égal à celui de la tranche n\'écarte que la tranche', function (): void {
    cibleAuxEffectifsAnciens(effectifs: 35);
    unDuStockEffectifs(tranche: '12');

    $colonnes = comparerLesEffectifs()->colonnes();

    expect($colonnes['effectifs'])->toMatchArray(['identiques' => 1, 'differents' => 0])
        ->and($colonnes['tranche_effectif'])->toMatchArray(['differents' => 1]);
});

test('rien ne reste écrit : ni l\'entreprise ni l\'historique ne changent', function (): void {
    $cible = cibleAuxEffectifsAnciens();
    unDuStockEffectifs();

    comparerLesEffectifs();

    expect($cible->refresh()->tranche_effectif)->toBeNull()
        ->and($cible->effectifs)->toBe(40)
        ->and($cible->effectifs_source)->toBeNull()
        ->and(HistoriqueTrancheEffectif::query()->count())->toBe(0);
});

test('domaines:comparer effectifs lance cette comparaison', function (): void {
    cibleAuxEffectifsAnciens();
    unDuStockEffectifs();

    expect(Artisan::call('domaines:comparer', ['domaine' => 'effectifs']))->toBe(0)
        ->and(Artisan::output())->toContain('tranche_effectif');
});
