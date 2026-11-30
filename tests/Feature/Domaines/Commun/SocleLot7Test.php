<?php

use App\Models\Company;
use App\Models\CompanyOfficer;
use App\Models\FinancialData;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/*
 * Le test de la migration défait puis refait des colonnes (DDL), ce qui valide implicitement la
 * transaction de `RefreshDatabase` : les tables sont vidées au démarrage et à la fin de chaque test.
 */
uses(DatabaseTruncation::class);

beforeEach(function (): void {
    $this->beforeApplicationDestroyed(fn () => $this->truncateTablesForAllConnections());
});

const MIGRATION_SIREN = 'database/migrations/2026_11_27_000001_ajouter_siren_aux_dirigeants_et_comptes.php';

test('les colonnes et les tables du lot dirigeants, comptes et effectifs existent', function (string $table, array $colonnes): void {
    expect(Schema::hasTable($table))->toBeTrue()
        ->and(Schema::hasColumns($table, $colonnes))->toBeTrue();
})->with([
    'dirigeants' => ['company_officers', ['siren', 'role_code', 'personne_cle', 'dirigeants_source', 'dirigeants_maj_le']],
    'comptes' => ['financial_data', [
        'siren',
        'compte_resultat_source', 'compte_resultat_maj_le',
        'bilan_source', 'bilan_maj_le',
        'revenue_source', 'revenue_maj_le',
        'profit_source', 'profit_maj_le',
        'total_assets_source', 'total_assets_maj_le',
        'equity_source', 'equity_maj_le',
    ]],
    'effectifs de l\'entreprise' => ['companies', [
        'tranche_effectif', 'annee_effectif', 'effectifs_source', 'effectifs_maj_le', 'rne_source', 'rne_maj_le',
    ]],
    'capital et opposition' => ['rne_entreprises', [
        'siren', 'company_id', 'capital', 'devise_capital', 'opposition_prospection',
        'rne_source', 'rne_maj_le', 'rne_introuvable_le', 'annuaire_essai_le',
    ]],
    'dépôts des comptes' => ['depots_comptes', [
        'annonce_id', 'siren', 'company_id', 'date_cloture', 'type_depot', 'confidentialite', 'date_parution',
    ]],
    'PDF des comptes' => ['comptes_pdf', ['siren', 'company_id', 'bilan_id', 'date_cloture', 'etat']],
    'historique des tranches' => ['historique_tranches_effectif', [
        'siren', 'tranche_effectif', 'annee_effectif', 'source', 'debut_le', 'fin_le',
    ]],
]);

test('la migration remplit le SIREN des dirigeants et des comptes existants, retirées comprises, sauf un SIREN vide ou trop long', function (): void {
    $active = Company::factory()->create(['siren' => '552100554']);
    $retiree = Company::factory()->create(['siren' => '732829320']);
    $retiree->delete();

    $sansIdentite = Company::factory()->create(['siren' => '']);
    $tropLong = Company::factory()->create(['siren' => '5521005540']);

    $migration = require base_path(MIGRATION_SIREN);
    $migration->down();

    foreach ([$active, $retiree, $sansIdentite, $tropLong] as $entreprise) {
        DB::table('company_officers')->insert(['company_id' => $entreprise->id, 'name' => 'Jeanne Martin', 'role' => 'Gérant']);
        DB::table('financial_data')->insert(['company_id' => $entreprise->id, 'fiscal_year_end' => '2024-12-31']);
    }

    $migration->up();

    $attendu = [$active->id => '552100554', $retiree->id => '732829320', $sansIdentite->id => null, $tropLong->id => null];

    expect(CompanyOfficer::query()->orderBy('company_id')->pluck('siren', 'company_id')->all())->toBe($attendu)
        ->and(FinancialData::query()->orderBy('company_id')->pluck('siren', 'company_id')->all())->toBe($attendu);
});

test('la migration défaite supprime les lignes sans entreprise, que la cascade aurait emportées', function (): void {
    $entreprise = Company::factory()->create();
    CompanyOfficer::factory()->create(['company_id' => $entreprise->id]);
    CompanyOfficer::factory()->create(['company_id' => null, 'siren' => '732829320']);

    $migration = require base_path(MIGRATION_SIREN);
    $migration->down();

    expect(DB::table('company_officers')->pluck('company_id')->all())->toBe([$entreprise->id]);

    $migration->up();
});

test('un second exercice de même clôture pour un SIREN sans entreprise est refusé', function (): void {
    // Sans entreprise, `company_id` vide échappe à l'index unique `(company_id, fiscal_year_end)` : seul
    // l'index sur le SIREN le refuse.
    FinancialData::factory()->create(['siren' => '552100554', 'company_id' => null, 'fiscal_year_end' => '2024-12-31']);

    expect(fn () => FinancialData::factory()->create(['siren' => '552100554', 'company_id' => null, 'fiscal_year_end' => '2024-12-31']))
        ->toThrow(UniqueConstraintViolationException::class);

    FinancialData::factory()->create(['siren' => '552100554', 'company_id' => null, 'fiscal_year_end' => '2023-12-31']);

    expect(FinancialData::query()->count())->toBe(2);
});

test('la fabrique prend le SIREN de l\'entreprise', function (): void {
    $entreprise = Company::factory()->create(['siren' => '552100554']);

    expect(CompanyOfficer::factory()->for($entreprise)->create()->siren)->toBe('552100554')
        ->and(FinancialData::factory()->create(['company_id' => $entreprise->id])->siren)->toBe('552100554');
});

test('le disque `entreprises` est à la racine du dossier que le volume de production monte', function (): void {
    expect(config('filesystems.disks.entreprises.root'))->toBe(storage_path('app/entreprises'))
        ->and(Storage::disk('entreprises')->path('bilans/essai.pdf'))->toBe(storage_path('app/entreprises/bilans/essai.pdf'));
});
