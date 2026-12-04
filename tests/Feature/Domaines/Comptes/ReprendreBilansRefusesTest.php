<?php

use App\Models\Company;
use App\Models\ComptePdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;

/**
 * `comptes:reprendre-bilans-refuses` : remise à télécharger des bilans refusés depuis une date (#611).
 */
uses(RefreshDatabase::class);

const TACHE_REPRENDRE_REFUSES = 'comptes:reprendre-bilans-refuses';

beforeEach(function (): void {
    Storage::fake('entreprises');
});

function bilanDansLEtat(string $etat, string $modifieLe): ComptePdf
{
    Date::setTestNow($modifieLe);
    $entreprise = Company::factory()->create();
    $pdf = ComptePdf::query()->create([
        'siren' => $entreprise->siren,
        'company_id' => $entreprise->id,
        'bilan_id' => 'bilan-'.$etat.'-'.$entreprise->id,
        'date_cloture' => '2025-12-31',
        'etat' => $etat,
    ]);
    Date::setTestNow();

    return $pdf;
}

test('les bilans refusés depuis la date sont effacés, pour être téléchargés de nouveau ; les autres restent', function (): void {
    $refuseRecent = bilanDansLEtat('refuse', '2026-12-02 00:17:14');
    $refuseAncien = bilanDansLEtat('refuse', '2026-12-01 23:59:59');
    $lu = bilanDansLEtat('lu', '2026-12-03 00:17:14');
    Storage::disk('entreprises')->put("bilans/{$refuseRecent->siren}/{$refuseRecent->bilan_id}.pdf", 'reste');

    expect(Artisan::call(TACHE_REPRENDRE_REFUSES, ['--depuis' => '2026-12-02']))->toBe(0)
        ->and(ComptePdf::query()->orderBy('id')->pluck('id')->all())->toBe([$refuseAncien->id, $lu->id])
        ->and(Storage::disk('entreprises')->exists("bilans/{$refuseRecent->siren}/{$refuseRecent->bilan_id}.pdf"))->toBeFalse()
        ->and(Artisan::output())->toContain('traités : 1');
});

test('l\'essai à blanc compte sans rien effacer', function (): void {
    bilanDansLEtat('refuse', '2026-12-03 00:17:14');

    expect(Artisan::call(TACHE_REPRENDRE_REFUSES, ['--depuis' => '2026-12-02', '--essai' => true]))->toBe(0)
        ->and(Artisan::output())->toContain('bilans refusés à reprendre : 1')
        ->and(ComptePdf::query()->count())->toBe(1);
});

test('sans date lisible, rien n\'est effacé et la tâche échoue', function (?string $depuis): void {
    bilanDansLEtat('refuse', '2026-12-03 00:17:14');

    expect(Artisan::call(TACHE_REPRENDRE_REFUSES, $depuis === null ? [] : ['--depuis' => $depuis]))->toBe(1)
        ->and(ComptePdf::query()->count())->toBe(1);
})->with([
    'absente' => [null],
    'mal formée' => ['02/12/2026'],
    'impossible' => ['2026-02-30'],
]);
