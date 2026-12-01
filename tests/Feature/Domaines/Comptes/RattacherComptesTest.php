<?php

use App\Models\Company;
use App\Models\DepotComptes;
use App\Models\FinancialData;
use App\Models\TacheAvancement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

/**
 * Rattachement par SIREN des comptes et des dépôts écrits avant l'entreprise (ADR-015).
 */
uses(RefreshDatabase::class);

const TACHE_RATTACHER_COMPTES = 'comptes:rattacher';
const SIREN_COMPTES_A_RATTACHER = '552100554';
const SIREN_COMPTES_DEJA_RATTACHE = '732829320';

/**
 * @param  array<string, mixed>  $remplace
 */
function compteSansEntreprise(string $siren, array $remplace = []): FinancialData
{
    return FinancialData::factory()->create($remplace + ['company_id' => null, 'siren' => $siren, 'fiscal_year' => 2020, 'fiscal_year_end' => '2020-12-31']);
}

function depotSansEntreprise(string $siren, string $annonce): DepotComptes
{
    return DepotComptes::query()->forceCreate(['annonce_id' => $annonce, 'siren' => $siren, 'company_id' => null]);
}

test('une entreprise créée plus tard reçoit ses comptes et ses dépôts', function (): void {
    compteSansEntreprise(SIREN_COMPTES_A_RATTACHER);
    depotSansEntreprise(SIREN_COMPTES_A_RATTACHER, 'C20260001');
    $entreprise = Company::factory()->create(['siren' => SIREN_COMPTES_A_RATTACHER]);

    expect(Artisan::call(TACHE_RATTACHER_COMPTES))->toBe(0)
        ->and(FinancialData::query()->sole()->company_id)->toBe($entreprise->id)
        ->and(DepotComptes::query()->sole()->company_id)->toBe($entreprise->id)
        ->and(Artisan::all()[TACHE_RATTACHER_COMPTES]->bilan()->traites)->toBe(2);
});

test('un SIREN sans entreprise reste sans company_id, et un rattachement existant ne bouge pas', function (): void {
    compteSansEntreprise(SIREN_COMPTES_A_RATTACHER);
    depotSansEntreprise(SIREN_COMPTES_A_RATTACHER, 'C20260001');
    Company::factory()->create(['siren' => SIREN_COMPTES_DEJA_RATTACHE]);
    $autre = Company::factory()->create();
    compteSansEntreprise(SIREN_COMPTES_DEJA_RATTACHE)->update(['company_id' => $autre->id]);

    expect(Artisan::call(TACHE_RATTACHER_COMPTES))->toBe(0)
        ->and(FinancialData::query()->where('siren', SIREN_COMPTES_A_RATTACHER)->sole()->company_id)->toBeNull()
        ->and(DepotComptes::query()->sole()->company_id)->toBeNull()
        ->and(FinancialData::query()->where('siren', SIREN_COMPTES_DEJA_RATTACHE)->sole()->company_id)->toBe($autre->id);
});

test('chaque exercice du SIREN est rattaché, même une clôture que l\'entreprise porte sous un autre SIREN', function (): void {
    $memeCloture = compteSansEntreprise(SIREN_COMPTES_A_RATTACHER, ['fiscal_year' => 2023, 'fiscal_year_end' => '2023-12-31']);
    $autreCloture = compteSansEntreprise(SIREN_COMPTES_A_RATTACHER, ['fiscal_year' => 2022, 'fiscal_year_end' => '2022-12-31']);
    $sansCloture = compteSansEntreprise(SIREN_COMPTES_A_RATTACHER, ['fiscal_year' => 2021, 'fiscal_year_end' => null]);
    $entreprise = Company::factory()->create(['siren' => SIREN_COMPTES_A_RATTACHER]);
    FinancialData::factory()->for($entreprise)->create(['fiscal_year' => 2023, 'fiscal_year_end' => '2023-12-31', 'siren' => '999999999']);

    expect(Artisan::call(TACHE_RATTACHER_COMPTES))->toBe(0)
        ->and($memeCloture->refresh()->company_id)->toBe($entreprise->id)
        ->and($autreCloture->refresh()->company_id)->toBe($entreprise->id)
        ->and($sansCloture->refresh()->company_id)->toBe($entreprise->id);
});

test('l\'entreprise retirée est rattachée comme les autres', function (): void {
    compteSansEntreprise(SIREN_COMPTES_A_RATTACHER);
    $entreprise = Company::factory()->create(['siren' => SIREN_COMPTES_A_RATTACHER]);
    $entreprise->delete();

    Artisan::call(TACHE_RATTACHER_COMPTES);

    expect(FinancialData::query()->sole()->company_id)->toBe($entreprise->id);
});

test('relancée, elle ne double rien et repart du début', function (): void {
    compteSansEntreprise(SIREN_COMPTES_A_RATTACHER);
    Company::factory()->create(['siren' => SIREN_COMPTES_A_RATTACHER]);

    Artisan::call(TACHE_RATTACHER_COMPTES);

    expect(TacheAvancement::query()->where('tache', TACHE_RATTACHER_COMPTES)->value('position'))->toBeNull()
        ->and(Artisan::call(TACHE_RATTACHER_COMPTES))->toBe(0)
        ->and(Artisan::all()[TACHE_RATTACHER_COMPTES]->bilan()->traites)->toBe(0);
});

test('une entreprise au SIREN mal formé se compte à part sans faire échouer la tâche', function (): void {
    Company::factory()->create(['siren' => '123456789']);
    compteSansEntreprise('123456789');
    depotSansEntreprise('123456789', 'C20260002');

    expect(Artisan::call(TACHE_RATTACHER_COMPTES))->toBe(0)
        ->and(FinancialData::query()->sole()->company_id)->toBeNull()
        ->and(DepotComptes::query()->sole()->company_id)->toBeNull();
});
