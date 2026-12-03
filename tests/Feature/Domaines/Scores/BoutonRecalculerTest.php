<?php

use App\Models\BodaccScan;
use App\Models\HistoriqueTrancheEffectif;
use App\Models\SireneEntreprise;
use App\Models\User;
use App\Models\VendeurScore;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;

/*
 * Le bouton « Recalculer » de la fiche vendeur passe par la porte des scores (`ScoreDuSiren`) : il rend la note que la
 * nuit écrirait, à la date d'aujourd'hui (ADR-016, R53).
 */
uses(RefreshDatabase::class);

const JOUR_DU_BOUTON = '2026-12-03 10:00:00';

/** SIREN à clé de Luhn juste : la porte refuse les mal formés. */
const SIREN_DU_BOUTON = '400000006';

beforeEach(function (): void {
    Date::setTestNow(JOUR_DU_BOUTON);
    CarbonImmutable::setTestNow(JOUR_DU_BOUTON);
});

afterEach(function (): void {
    Date::setTestNow();
    CarbonImmutable::setTestNow();
});

function unVendeurDuBouton(): void
{
    HistoriqueTrancheEffectif::query()->create(['siren' => SIREN_DU_BOUTON, 'tranche_effectif' => '12', 'source' => 'sirene', 'debut_le' => '2023-01-01', 'fin_le' => null]);
    SireneEntreprise::query()->forceCreate([
        'siren' => SIREN_DU_BOUTON, 'raison_sociale' => 'Boulangerie', 'categorie_juridique' => '5710', 'code_naf' => '47.11Z', 'est_employeur' => true,
        'tranche_effectif' => '12', 'code_postal' => '75008', 'ville' => 'Paris', 'departement' => '75', 'date_creation' => '2010-01-01',
        'imported_at' => '2026-11-01 00:00:00',
    ]);
}

test('le bouton Recalculer passe par la porte des scores', function (): void {
    unVendeurDuBouton();
    BodaccScan::factory()->create([
        'siren' => SIREN_DU_BOUTON, 'type_annonce' => 'modification', 'date_publication' => '2026-06-10', 'scan_year' => 2026,
        'bodacc_raw' => ['fields' => ['modificationsgenerales' => 'Modification du capital social']],
    ]);
    // Sur une vente de fonds, le SIREN est celui de l'acquéreur : l'ancien calcul l'excluait (404), la porte le note.
    BodaccScan::factory()->cession()->create(['siren' => SIREN_DU_BOUTON, 'date_publication' => '2025-06-01', 'scan_year' => 2025]);

    $reponse = $this->actingAs(User::factory()->create())
        ->postJson('/api/module-vendeur/vendeurs/'.SIREN_DU_BOUTON.'/recalculate-score')
        ->assertOk()
        ->assertJsonPath('success', true);
    $ecrite = VendeurScore::query()->where('siren', SIREN_DU_BOUTON)->firstOrFail();

    expect($reponse->json('score'))->toBe($ecrite->score)
        ->and($reponse->json('level'))->toBe($ecrite->level);

    Artisan::call('scores:calculer-vendeurs');

    expect(VendeurScore::query()->where('siren', SIREN_DU_BOUTON)->value('score'))->toBe($ecrite->score);
});

test('un SIREN hors de la population vendeur rend 404, sans note écrite', function (): void {
    $this->actingAs(User::factory()->create())
        ->postJson('/api/module-vendeur/vendeurs/'.SIREN_DU_BOUTON.'/recalculate-score')
        ->assertNotFound()
        ->assertJsonPath('success', false);

    expect(VendeurScore::query()->where('siren', SIREN_DU_BOUTON)->exists())->toBeFalse();
});
