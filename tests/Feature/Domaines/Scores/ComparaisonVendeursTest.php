<?php

use App\Domaines\Commun\Comparaison\Banc;
use App\Domaines\Commun\Comparaison\Rapport;
use App\Domaines\Scores\Comparaison\ComparaisonVendeurs;
use App\Models\BodaccScan;
use App\Models\HistoriqueTrancheEffectif;
use App\Models\SireneEntreprise;
use App\Models\VendeurPotentiel;
use App\Models\VendeurScore;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;

/*
 * Comparaison, vendeur par vendeur, de la ligne que l'ancien calcul a écrite à celle que le nouveau écrirait
 * (ADR-011, ADR-016) : lancée avant la bascule par `domaines:comparer vendeurs`, rien ne reste en base.
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    Date::setTestNow('2026-12-03 10:00:00');
    CarbonImmutable::setTestNow('2026-12-03 10:00:00');
});

afterEach(function (): void {
    Date::setTestNow();
    CarbonImmutable::setTestNow();
});

/**
 * Un vendeur de l'ancien calcul : une ligne sans empreinte, notée 80, que le nouveau calcul note autrement.
 */
function vendeurDeLAncienCalcul(string $siren, bool $dansLeStock = true): void
{
    VendeurPotentiel::query()->create(['siren' => $siren, 'vendeur_score' => 80, 'vendeur_level' => 'tres_probable', 'vendeur_confidence' => 'high', 'nb_signaux' => 4, 'is_patrimonial' => 0]);
    VendeurScore::query()->create(['siren' => $siren, 'score' => 80, 'level' => 'tres_probable', 'confidence' => 'high', 'details' => [], 'recommendation' => 'ancien', 'calculated_at' => '2026-12-01 00:00:00']);

    if ($dansLeStock) {
        HistoriqueTrancheEffectif::query()->create(['siren' => $siren, 'tranche_effectif' => '12', 'source' => 'sirene', 'debut_le' => '2023-01-01', 'fin_le' => null]);
        SireneEntreprise::query()->forceCreate([
            'siren' => $siren, 'categorie_juridique' => '5710', 'code_naf' => '47.11Z', 'est_employeur' => true, 'tranche_effectif' => '12',
            'date_creation' => '2015-01-01', 'imported_at' => '2026-11-01 00:00:00',
        ]);
    }
}

function comparerLesVendeurs(int $echantillon = 10): Rapport
{
    return app(Banc::class)->comparer(app(ComparaisonVendeurs::class), $echantillon, 5);
}

test('la comparaison des vendeurs est inscrite', function (): void {
    expect(config('comparaison.domaines.vendeurs'))->toBe(ComparaisonVendeurs::class);

    vendeurDeLAncienCalcul('552100554');
    Artisan::call('domaines:comparer', ['domaine' => 'vendeurs', '--echantillon' => 5]);
    $sortie = Artisan::output();

    expect($sortie)->toContain('vendeur_score')
        ->and($sortie)->toContain('vendeur_score · clé 552100554 : ancien « 80 », nouveau « 0 »')
        ->and($sortie)->toContain('Clés en erreur : 0');
});

test('l\'échantillon est pris parmi les vendeurs de l\'ancien calcul, borné', function (): void {
    foreach (['552100554', '732829320', '853096303'] as $siren) {
        vendeurDeLAncienCalcul($siren);
    }

    expect(app(ComparaisonVendeurs::class)->cles(10))->toHaveCount(3)
        ->and(app(ComparaisonVendeurs::class)->cles(2))->toHaveCount(2);
});

test('la note, le niveau et les signaux de l\'ancien calcul sont comparés à ceux du barème, écart par colonne', function (): void {
    vendeurDeLAncienCalcul('552100554');
    BodaccScan::factory()->create(['siren' => '552100554', 'type_annonce' => 'modification', 'date_publication' => '2025-06-10', 'bodacc_raw' => ['fields' => ['modificationsgenerales' => 'Modification du capital']]]);

    $colonnes = comparerLesVendeurs()->colonnes();

    expect($colonnes['vendeur_score'])->toMatchArray(['differents' => 1])
        ->and($colonnes['vendeur_score']['exemples'][0])->toBe(['552100554', '80', '27'])
        ->and($colonnes['vendeur_level']['exemples'][0])->toBe(['552100554', 'tres_probable', 'probable'])
        ->and($colonnes['nb_signaux']['exemples'][0])->toBe(['552100554', '4', '1'])
        ->and($colonnes['signal_capital']['exemples'][0])->toBe(['552100554', '0', '1'])
        ->and($colonnes['dans_la_population'])->toMatchArray(['identiques' => 1, 'differents' => 0]);
});

test('un vendeur de l\'ancien calcul hors de la population du nouveau est signalé', function (): void {
    vendeurDeLAncienCalcul('552100554', dansLeStock: false);

    $colonnes = comparerLesVendeurs()->colonnes();

    expect($colonnes['dans_la_population'])->toMatchArray(['differents' => 1])
        ->and($colonnes['dans_la_population']['exemples'][0])->toBe(['552100554', '1', '0'])
        ->and($colonnes['vendeur_score']['exemples'][0])->toBe(['552100554', '80', null]);
});

test('la comparaison n\'écrit rien en base', function (): void {
    vendeurDeLAncienCalcul('552100554');
    vendeurDeLAncienCalcul('732829320', dansLeStock: false);

    comparerLesVendeurs();

    expect(VendeurPotentiel::query()->orderBy('siren')->pluck('vendeur_score', 'siren')->all())->toBe(['552100554' => 80, '732829320' => 80])
        ->and(VendeurPotentiel::query()->whereNotNull('empreinte')->count())->toBe(0)
        ->and(VendeurScore::query()->where('recommendation', 'ancien')->count())->toBe(2);
});
