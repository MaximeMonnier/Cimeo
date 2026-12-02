<?php

use App\Models\Company;
use App\Models\CompanyValuation;
use App\Models\Vente;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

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
