<?php

use App\Models\Company;
use App\Models\FinancialData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

/**
 * Reprise des exercices qu'une année garde en trop (R38, #550) : la clôture la plus tardive de
 * l'année reste, les autres lignes s'effacent ; `--essai` compte sans écrire.
 */
uses(RefreshDatabase::class);

const TACHE_EXERCICES_EN_DOUBLE = 'comptes:reprendre-exercices-en-double';
const SIREN_EN_DOUBLE = '552100554';
const SIREN_EN_DOUBLE_AUTRE = '732829320';

/**
 * Deux années en double sur un SIREN (deux clôtures datées ; une datée et une sans clôture), une
 * année seule, et une année en double sur un second SIREN, dont deux lignes sans clôture.
 *
 * @return array<string, FinancialData> les lignes qui doivent rester
 */
function exercicesEnDouble(): array
{
    $entreprise = Company::factory()->create(['siren' => SIREN_EN_DOUBLE]);
    $autre = Company::factory()->create(['siren' => SIREN_EN_DOUBLE_AUTRE]);
    $ligne = fn (Company $de, ?string $cloture, int $annee): FinancialData => FinancialData::factory()->for($de)->create(['fiscal_year' => $annee, 'fiscal_year_end' => $cloture]);

    $ligne($entreprise, '2019-06-30', 2019);
    $tardive2019 = $ligne($entreprise, '2019-12-31', 2019);
    $ligne($entreprise, null, 2020);
    $datee2020 = $ligne($entreprise, '2020-03-31', 2020);
    $seule2021 = $ligne($entreprise, '2021-12-31', 2021);
    $premiere = $ligne($autre, null, 2018);
    $ligne($autre, null, 2018);

    return ['2019' => $tardive2019, '2020' => $datee2020, '2021' => $seule2021, 'autre' => $premiere];
}

test('la clôture la plus tardive de chaque année reste, les autres lignes de l\'année s\'effacent', function (): void {
    $restantes = exercicesEnDouble();

    expect(Artisan::call(TACHE_EXERCICES_EN_DOUBLE))->toBe(0)
        ->and(FinancialData::query()->orderBy('id')->pluck('id')->all())->toBe(array_map(fn (FinancialData $ligne): int => $ligne->id, array_values($restantes)))
        ->and(Artisan::output())->toContain('années en double : 3, lignes effacées : 3')
        ->and(Artisan::all()[TACHE_EXERCICES_EN_DOUBLE]->bilan()->traites)->toBe(3);
});

test('l\'essai à blanc compte sans rien effacer', function (): void {
    exercicesEnDouble();

    expect(Artisan::call(TACHE_EXERCICES_EN_DOUBLE, ['--essai' => true]))->toBe(0)
        ->and(FinancialData::query()->count())->toBe(7)
        ->and(Artisan::output())->toContain('années en double : 3, lignes à effacer : 3');
});

test('les SIREN se parcourent par lots, sans en sauter', function (): void {
    $restantes = exercicesEnDouble();
    // 1000 SIREN en double avant les deux autres : ils remplissent le premier lot, le second porte les deux autres.
    foreach (range(1, 1000) as $rang) {
        foreach (['2023-06-30', '2023-12-31'] as $cloture) {
            FinancialData::factory()->create(['company_id' => null, 'siren' => sprintf('1%08d', $rang), 'fiscal_year' => 2023, 'fiscal_year_end' => $cloture]);
        }
    }

    Artisan::call(TACHE_EXERCICES_EN_DOUBLE);

    expect(FinancialData::query()->whereIn('siren', [SIREN_EN_DOUBLE, SIREN_EN_DOUBLE_AUTRE])->orderBy('id')->pluck('id')->all())
        ->toBe(array_map(fn (FinancialData $ligne): int => $ligne->id, array_values($restantes)))
        ->and(FinancialData::query()->where('fiscal_year_end', '2023-06-30')->count())->toBe(0)
        ->and(FinancialData::query()->count())->toBe(1004)
        ->and(Artisan::output())->toContain('années en double : 1003, lignes effacées : 1003');
});
