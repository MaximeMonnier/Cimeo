<?php

use App\Domaines\Scores\Regles\ScoreVendeur;
use App\Domaines\Scores\Regles\VerificationDuScoreVendeur;
use App\Models\BodaccScan;
use App\Models\HistoriqueTrancheEffectif;
use App\Models\Listing;
use App\Models\SireneEntreprise;
use App\Models\VendeurPotentiel;
use App\Models\VendeurScore;
use App\Models\Vente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

/*
 * `scores:verifier-vendeur` : la part des vendues dans les 24 mois parmi les mieux notées, comparée à la population,
 * sur les trois preuves puis sur presse et tribunal (ADR-016).
 */
uses(RefreshDatabase::class);

function entrepriseVerifiee(string $siren, bool $capital = false, int $changementsDeDirection = 0): void
{
    SireneEntreprise::query()->forceCreate([
        'siren' => $siren, 'categorie_juridique' => '5710', 'code_naf' => '47.11Z', 'est_employeur' => true, 'tranche_effectif' => '12',
        'date_creation' => '2015-01-01', 'imported_at' => '2026-11-01 00:00:00',
    ]);
    HistoriqueTrancheEffectif::query()->create(['siren' => $siren, 'tranche_effectif' => '12', 'source' => 'sirene', 'debut_le' => '2023-01-01', 'fin_le' => null]);

    if ($capital) {
        BodaccScan::factory()->create(['siren' => $siren, 'type_annonce' => 'modification', 'date_publication' => '2024-06-01', 'bodacc_raw' => ['fields' => ['modificationsgenerales' => 'Modification du capital']]]);
    }

    for ($i = 1; $i <= $changementsDeDirection; $i++) {
        BodaccScan::factory()->create(['siren' => $siren, 'type_annonce' => 'modification', 'date_publication' => "2024-0{$i}-15", 'bodacc_raw' => ['fields' => ['modificationsgenerales' => 'Changement de gérant']]]);
    }
}

function venteVerifiee(string $siren, string $preuve): void
{
    Vente::query()->create(['siren' => $siren, 'preuve' => $preuve, 'vendue_le' => '2025-03-01', 'reference' => $preuve.'-'.$siren]);
}

/**
 * Dix entreprises : deux à 50 points qui vendent (presse), une à 27 qui vend un fonds, sept sans signal dont une qui
 * vend (tribunal).
 */
function populationVerifiee(): void
{
    entrepriseVerifiee('100000001', capital: true, changementsDeDirection: 2);
    entrepriseVerifiee('100000002', capital: true, changementsDeDirection: 2);
    entrepriseVerifiee('100000003', capital: true);

    foreach (range(4, 10) as $rang) {
        entrepriseVerifiee((string) (100_000_000 + $rang));
    }

    venteVerifiee('100000001', Vente::PRESSE);
    venteVerifiee('100000002', Vente::PRESSE);
    venteVerifiee('100000003', Vente::FONDS);
    venteVerifiee('100000004', Vente::TRIBUNAL);
}

function verifierAu(string $jour): string
{
    Artisan::call('scores:verifier-vendeur', ['--au' => $jour]);

    return Artisan::output();
}

test('la vérification range la population par note et compte les vendues, par preuve', function (): void {
    populationVerifiee();

    $sortie = verifierAu('2024-11-30');
    [$toutes, $presseEtTribunal] = explode('== presse et tribunal seuls', $sortie);

    expect($sortie)->toContain('Vérification au 2024-11-30, ventes publiées jusqu\'au 2026-11-30, barème version '.ScoreVendeur::VERSION)
        ->and($sortie)->toContain('Candidats lus : 10 ; la population notée et les niveaux suivent.')
        ->and($toutes)->toContain("population\t-\t10\t100.00\t4\t40.00\t1.00")
        ->and($toutes)->toContain("1 % les mieux notées\t50\t2\t20.00\t2\t100.00\t2.50")
        ->and($toutes)->toContain("10 % les mieux notées\t50\t2\t20.00\t2\t100.00\t2.50")
        ->and($toutes)->toContain("niveau tres_probable\t45\t2\t20.00\t2\t100.00\t2.50")
        ->and($toutes)->toContain("niveau probable\t25\t1\t10.00\t1\t100.00\t2.50")
        ->and($toutes)->toContain("niveau possible\t-\t0\t0.00\t0\t-\t-")
        ->and($toutes)->toContain("niveau faible\t0\t7\t70.00\t1\t14.29\t0.36")
        // Presse et tribunal seuls : la vente de fonds de la troisième n'est pas comptée.
        ->and($presseEtTribunal)->toContain("population\t-\t10\t100.00\t3\t30.00\t1.00")
        ->and($presseEtTribunal)->toContain("niveau probable\t25\t1\t10.00\t0\t0.00\t0.00")
        ->and($presseEtTribunal)->toContain("niveau tres_probable\t45\t2\t20.00\t2\t100.00\t3.33");
});

test('une part plus large prend d\'autres notes jusqu\'à atteindre la part voulue', function (): void {
    $verification = new VerificationDuScoreVendeur;

    foreach (range(1, 20) as $rang) {
        $verification->ajouter($rang, 'faible', $rang > 18);
    }

    $lignes = array_column($verification->lignes(), null, 'groupe');

    // 20 entreprises, notes de 1 à 20 : 1 % = 1 entreprise (note 20), 5 % = 1, 10 % = 2 (notes 20 et 19).
    expect($lignes['1 % les mieux notées'])->toMatchArray(['note_minimale' => 20, 'porteurs' => 1, 'vendues' => 1])
        ->and($lignes['5 % les mieux notées'])->toMatchArray(['note_minimale' => 20, 'porteurs' => 1])
        ->and($lignes['10 % les mieux notées'])->toMatchArray(['note_minimale' => 19, 'porteurs' => 2, 'vendues' => 2, 'rapport' => 10.0]);
});

test('une population vide donne des lignes sans taux', function (): void {
    $lignes = (new VerificationDuScoreVendeur)->lignes();

    expect($lignes[0])->toMatchArray(['groupe' => 'population', 'porteurs' => 0, 'taux' => null, 'rapport' => null, 'part' => null])
        ->and(array_column($lignes, 'porteurs'))->each->toBe(0);
});

test('les notes ne comptent pas le bonus d\'une annonce, inconnue sur le passé', function (): void {
    entrepriseVerifiee('100000001');
    Listing::query()->create(['source' => 'jal', 'external_id' => 'a', 'siren' => '100000001', 'is_active' => true]);

    expect(verifierAu('2024-11-30'))->toContain("niveau faible\t0\t1")
        ->and(verifierAu('2024-11-30'))->not->toContain("niveau possible\t10\t1");
});

test('la vérification n\'écrit rien en base', function (): void {
    populationVerifiee();
    $ventes = Vente::query()->count();

    verifierAu('2024-11-30');

    expect(Vente::query()->count())->toBe($ventes)
        ->and(VendeurPotentiel::query()->count())->toBe(0)
        ->and(VendeurScore::query()->count())->toBe(0);
});

test('un jour mal écrit est un échec, sans vérification', function (string $jour): void {
    populationVerifiee();

    expect(Artisan::call('scores:verifier-vendeur', ['--au' => $jour]))->toBe(1)
        ->and(Artisan::output())->not->toContain('Vérification au');
})->with(['2024/11/30', '30-11-2024', 'hier']);

test('un horizon qui dépasse aujourd\'hui est signalé', function (): void {
    expect(verifierAu('2999-01-01'))->toContain('après aujourd\'hui');
});
