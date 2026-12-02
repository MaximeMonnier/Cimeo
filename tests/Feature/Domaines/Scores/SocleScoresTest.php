<?php

use App\Models\Company;
use App\Models\CompanyValuation;
use App\Models\Vente;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Le test de la migration défait puis refait des colonnes (DDL) : les tables sont vidées au démarrage
 * et à la fin de chaque test, comme dans `SocleLot7Test`.
 */
uses(DatabaseTruncation::class);

beforeEach(function (): void {
    $this->beforeApplicationDestroyed(fn () => $this->truncateTablesForAllConnections());
});

const MIGRATION_VALORISATION_UNIQUE = 'database/migrations/2026_12_02_000003_rendre_unique_valorisation_par_entreprise.php';

test('les tables du socle des scores ont leurs colonnes', function (string $table, array $colonnes): void {
    expect(Schema::hasTable($table))->toBeTrue()
        ->and(Schema::hasColumns($table, $colonnes))->toBeTrue();
})->with([
    'ventes' => ['ventes', ['siren', 'preuve', 'vendue_le', 'reference', 'created_at', 'updated_at']],
    'provenance des scores' => ['companies', ['scores_source', 'scores_maj_le']],
    'vendeurs potentiels' => ['vendeur_potentiels', ['fragile', 'a_vendu_le', 'base_valorisation', 'empreinte']],
    'score reprise' => ['opportunity_scores', ['empreinte']],
    'valorisations' => ['company_valuations', ['siren', 'base', 'empreinte']],
]);

test('une preuve de vente ne s\'écrit qu\'une fois', function (): void {
    $vente = ['siren' => '552100554', 'preuve' => Vente::PRESSE, 'vendue_le' => '2026-01-10', 'reference' => 'article-1'];
    Vente::query()->create($vente);

    Vente::query()->create(['preuve' => Vente::FONDS] + $vente);
    Vente::query()->create(['reference' => 'article-2'] + $vente);

    expect(fn () => Vente::query()->create($vente))->toThrow(UniqueConstraintViolationException::class)
        ->and(Vente::query()->count())->toBe(3);
});

test('une valorisation enregistrée reprend le SIREN de son entreprise', function (): void {
    $entreprise = Company::factory()->create(['siren' => '552100554']);

    $valorisation = CompanyValuation::factory()->create(['company_id' => $entreprise->id]);

    expect($valorisation->fresh()->siren)->toBe('552100554');
});

test('une valorisation qui porte déjà un SIREN le garde', function (): void {
    $entreprise = Company::factory()->create(['siren' => '552100554']);

    $valorisation = CompanyValuation::factory()->create(['company_id' => $entreprise->id, 'siren' => '732829320']);

    expect($valorisation->fresh()->siren)->toBe('732829320');
});

test('deux valorisations d\'une entreprise sont refusées', function (): void {
    $entreprise = Company::factory()->create(['siren' => '552100554']);
    CompanyValuation::factory()->create(['company_id' => $entreprise->id]);

    expect(fn () => CompanyValuation::factory()->create(['company_id' => $entreprise->id]))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('une valorisation peut n\'avoir aucune entreprise, mais un seul SIREN', function (): void {
    CompanyValuation::factory()->create(['company_id' => null, 'siren' => '552100554']);
    CompanyValuation::factory()->create(['company_id' => null, 'siren' => '732829320']);

    expect(fn () => CompanyValuation::factory()->create(['company_id' => null, 'siren' => '552100554']))
        ->toThrow(UniqueConstraintViolationException::class)
        ->and(CompanyValuation::query()->count())->toBe(2);
});

test('la migration remplit le SIREN des valorisations existantes, entreprise supprimée comprise', function (): void {
    $migration = require base_path(MIGRATION_VALORISATION_UNIQUE);
    $migration->down();

    $vivante = Company::factory()->create(['siren' => '552100554']);
    $supprimee = Company::factory()->create(['siren' => '732829320']);
    DB::table('company_valuations')->insert([
        ['company_id' => $vivante->id, 'valuation_min' => 1, 'valuation_median' => 2, 'valuation_max' => 3, 'confidence' => 'low', 'methods_used' => '[]'],
        ['company_id' => $supprimee->id, 'valuation_min' => 1, 'valuation_median' => 2, 'valuation_max' => 3, 'confidence' => 'low', 'methods_used' => '[]'],
    ]);
    $supprimee->delete();

    $migration->up();

    expect(CompanyValuation::query()->orderBy('company_id')->pluck('siren')->all())->toBe(['552100554', '732829320']);
});

test('la migration s\'arrête avant tout changement quand une entreprise a deux valorisations', function (): void {
    $migration = require base_path(MIGRATION_VALORISATION_UNIQUE);
    $migration->down();

    $entreprise = Company::factory()->create(['siren' => '552100554']);
    $ligne = ['company_id' => $entreprise->id, 'valuation_min' => 1, 'valuation_median' => 2, 'valuation_max' => 3, 'confidence' => 'low', 'methods_used' => '[]'];
    DB::table('company_valuations')->insert([$ligne, $ligne]);

    expect(fn () => $migration->up())->toThrow(RuntimeException::class, '1 entreprise(s) à plusieurs valorisations')
        ->and(CompanyValuation::query()->whereNotNull('siren')->count())->toBe(0);

    DB::table('company_valuations')->limit(1)->delete();
    $migration->up();

    expect(CompanyValuation::query()->value('siren'))->toBe('552100554');
});
