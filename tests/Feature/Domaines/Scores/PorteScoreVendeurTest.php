<?php

use App\Domaines\Scores\Portes\ScoreDuSiren;
use App\Models\BodaccScan;
use App\Models\HistoriqueTrancheEffectif;
use App\Models\SireneEntreprise;
use App\Models\VendeurPotentiel;
use App\Models\VendeurScore;
use App\Models\Vente;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;

/*
 * Le bouton « Recalculer » de la fiche vendeur passe par la porte `ScoreDuSiren` : même note que la tâche de nuit
 * (R53, ADR-016), jamais un second calcul.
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

function unVendeurDeLaPorte(string $siren, string $categorie = '5710'): void
{
    HistoriqueTrancheEffectif::query()->create(['siren' => $siren, 'tranche_effectif' => '12', 'source' => 'sirene', 'debut_le' => '2023-01-01', 'fin_le' => null]);
    SireneEntreprise::query()->forceCreate([
        'siren' => $siren, 'categorie_juridique' => $categorie, 'code_naf' => '47.11Z', 'est_employeur' => true, 'tranche_effectif' => '12',
        'date_creation' => '1999-01-01', 'imported_at' => '2026-11-01 00:00:00',
    ]);
}

test('la porte calcule le même score que la tâche de nuit', function (): void {
    unVendeurDeLaPorte('552100554');
    BodaccScan::factory()->create(['siren' => '552100554', 'type_annonce' => 'modification', 'date_publication' => '2025-06-10', 'bodacc_raw' => ['fields' => ['modificationsgenerales' => 'Modification du capital social et changement du gérant']]]);
    BodaccScan::factory()->create(['siren' => '552100554', 'type_annonce' => 'modification', 'date_publication' => '2025-07-10', 'bodacc_raw' => ['fields' => ['modificationsgenerales' => 'Transfert du siège']]]);

    Artisan::call('scores:calculer-vendeurs');
    $nuit = VendeurScore::query()->where('siren', '552100554')->firstOrFail();
    $ligneDeNuit = VendeurPotentiel::query()->where('siren', '552100554')->firstOrFail();
    VendeurScore::query()->delete();
    VendeurPotentiel::query()->delete();

    $porte = resolve(ScoreDuSiren::class)->calculer('552100554');

    expect($porte)->not->toBeNull()
        ->and($porte->only(['score', 'level', 'confidence', 'details', 'recommendation', 'empreinte']))->toBe($nuit->only(['score', 'level', 'confidence', 'details', 'recommendation', 'empreinte']))
        ->and($porte->score)->toBe(27 + 9 + 8 + 7)
        ->and(VendeurPotentiel::query()->where('siren', '552100554')->firstOrFail()->only(['vendeur_score', 'empreinte']))
        ->toBe($ligneDeNuit->only(['vendeur_score', 'empreinte']));
});

test('un SIREN mal formé ne donne aucun score', function (): void {
    expect(resolve(ScoreDuSiren::class)->calculer('123'))->toBeNull()
        ->and(VendeurScore::query()->count())->toBe(0);
});

test('un SIREN hors de la population ne donne aucun score et perd sa ligne', function (): void {
    unVendeurDeLaPorte('552100554');
    resolve(ScoreDuSiren::class)->calculer('552100554');
    expect(VendeurScore::query()->count())->toBe(1);

    Vente::query()->create(['siren' => '552100554', 'preuve' => Vente::PRESSE, 'vendue_le' => '2026-06-01', 'reference' => 'article-1']);

    expect(resolve(ScoreDuSiren::class)->calculer('552100554'))->toBeNull()
        ->and(VendeurScore::query()->count())->toBe(0)
        ->and(VendeurPotentiel::query()->count())->toBe(0);
});

test('une société de détention ne reçoit pas de score', function (): void {
    unVendeurDeLaPorte('552100554', '6540');

    expect(resolve(ScoreDuSiren::class)->calculer('552100554'))->toBeNull()
        ->and(VendeurPotentiel::query()->where('siren', '552100554')->firstOrFail()->is_patrimonial)->toBe(1);
});
