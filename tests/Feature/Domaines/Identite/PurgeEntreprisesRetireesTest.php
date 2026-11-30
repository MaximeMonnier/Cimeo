<?php

use App\Models\Company;
use App\Models\CompanyOfficer;
use App\Models\ComptePdf;
use App\Models\DepotComptes;
use App\Models\FinancialData;
use App\Models\OpportunityScore;
use App\Models\RneEntreprise;
use App\Models\TacheAvancement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;

uses(RefreshDatabase::class);

const TACHE_PURGE = 'identite:purger-entreprises-retirees';

beforeEach(function (): void {
    Date::setTestNow('2026-11-21 10:00:00');
});

/**
 * Une entreprise retirée il y a `$joursDepuis` jours (`null` : active), dotée d'un score, que la
 * purge emporte, et d'un exercice, qu'elle garde par SIREN.
 */
function entrepriseRetiree(?int $joursDepuis): Company
{
    $entreprise = Company::factory()->create([
        'deleted_at' => $joursDepuis === null ? null : Date::now()->subDays($joursDepuis),
    ]);

    OpportunityScore::factory()->create(['company_id' => $entreprise->id]);
    FinancialData::factory()->create(['company_id' => $entreprise->id]);

    return $entreprise;
}

/** @return list<int> clés des entreprises encore en base, retirées comprises */
function entreprisesRestantes(): array
{
    return Company::withTrashed()->orderBy('id')->pluck('id')->all();
}

test('une entreprise retirée depuis plus de 90 jours est supprimée avec son score, les autres restent', function (): void {
    $ancienne = entrepriseRetiree(91);
    $recente = entrepriseRetiree(89);
    $active = entrepriseRetiree(null);

    expect(Artisan::call(TACHE_PURGE))->toBe(0)
        ->and(entreprisesRestantes())->toBe([$recente->id, $active->id])
        ->and(OpportunityScore::query()->where('company_id', $ancienne->id)->exists())->toBeFalse()
        ->and(OpportunityScore::query()->whereIn('company_id', [$recente->id, $active->id])->count())->toBe(2)
        ->and(FinancialData::query()->whereIn('company_id', [$recente->id, $active->id])->count())->toBe(2)
        ->and($active->fresh()->trashed())->toBeFalse()
        ->and(Artisan::all()[TACHE_PURGE]->bilan()->traites)->toBe(1);
});

test('les dirigeants, le capital, les comptes, les dépôts et les PDF d\'une entreprise purgée restent par SIREN', function (): void {
    $ancienne = entrepriseRetiree(91);
    $parSiren = ['company_id' => $ancienne->id, 'siren' => $ancienne->siren];
    CompanyOfficer::factory()->create(['company_id' => $ancienne->id]);
    RneEntreprise::query()->create($parSiren);
    DepotComptes::query()->create([...$parSiren, 'annonce_id' => 'A1']);
    ComptePdf::query()->create([...$parSiren, 'bilan_id' => 'B1']);
    $garde = ['company_id' => null, 'siren' => $ancienne->siren];

    expect(Artisan::call(TACHE_PURGE))->toBe(0)
        ->and(Company::withTrashed()->find($ancienne->id))->toBeNull()
        ->and(CompanyOfficer::query()->sole()->only(['company_id', 'siren']))->toBe($garde)
        ->and(FinancialData::query()->sole()->only(['company_id', 'siren']))->toBe($garde)
        ->and(RneEntreprise::query()->sole()->only(['company_id', 'siren']))->toBe($garde)
        ->and(DepotComptes::query()->sole()->only(['company_id', 'siren']))->toBe($garde)
        ->and(ComptePdf::query()->sole()->only(['company_id', 'siren']))->toBe($garde);
});

test('`--jours` règle l\'ancienneté du retrait', function (): void {
    $ancienne = entrepriseRetiree(11);
    $recente = entrepriseRetiree(9);

    expect(Artisan::call(TACHE_PURGE, ['--jours' => 10]))->toBe(0)
        ->and(entreprisesRestantes())->toBe([$recente->id])
        ->and(Company::withTrashed()->find($ancienne->id))->toBeNull();
});

test('un `--jours` qui n\'est pas un entier positif est un échec, sans rien supprimer', function (string $jours): void {
    entrepriseRetiree(91);
    entrepriseRetiree(1);

    expect(Artisan::call(TACHE_PURGE, ['--jours' => $jours]))->toBe(1)
        ->and(entreprisesRestantes())->toHaveCount(2);
})->with(['zéro' => '0', 'négatif' => '-5', 'texte' => 'tout']);

test('une entreprise en échec est comptée, et la suivante est supprimée', function (): void {
    $bloquee = entrepriseRetiree(91);
    $suivante = entrepriseRetiree(92);

    Company::forceDeleting(function (Company $entreprise) use ($bloquee): void {
        if ($entreprise->is($bloquee)) {
            throw new RuntimeException('suppression refusée');
        }
    });

    expect(Artisan::call(TACHE_PURGE))->toBe(1)
        ->and(entreprisesRestantes())->toBe([$bloquee->id])
        ->and(Company::withTrashed()->find($suivante->id))->toBeNull()
        ->and(Artisan::all()[TACHE_PURGE]->bilan()->echecs)->toBe(1)
        ->and(Artisan::all()[TACHE_PURGE]->bilan()->premiereErreur)->toBe('suppression refusée');
});

test('une purge interrompue reprend après la dernière entreprise traitée, puis repart du début', function (): void {
    $premiere = entrepriseRetiree(91);
    entrepriseRetiree(91);
    TacheAvancement::query()->create(['tache' => TACHE_PURGE, 'position' => (string) $premiere->id]);

    expect(Artisan::call(TACHE_PURGE))->toBe(0)
        ->and(entreprisesRestantes())->toBe([$premiere->id])
        ->and(TacheAvancement::query()->where('tache', TACHE_PURGE)->value('position'))->toBeNull();

    expect(Artisan::call(TACHE_PURGE))->toBe(0)
        ->and(entreprisesRestantes())->toBe([]);
});

test('une relance ne supprime rien de plus', function (): void {
    entrepriseRetiree(91);
    $recente = entrepriseRetiree(89);

    Artisan::call(TACHE_PURGE);

    expect(Artisan::call(TACHE_PURGE))->toBe(0)
        ->and(entreprisesRestantes())->toBe([$recente->id])
        ->and(Artisan::all()[TACHE_PURGE]->bilan()->traites)->toBe(0);
});
