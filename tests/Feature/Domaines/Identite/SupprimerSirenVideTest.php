<?php

use App\Models\BodaccAnnouncement;
use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

uses(RefreshDatabase::class);

const TACHE_SIREN_VIDE = 'identite:supprimer-siren-vide';

function entrepriseAuSirenVide(): Company
{
    return Company::factory()->create(['siren' => '', 'name' => 'N/A', 'is_target' => true]);
}

test('l\'entreprise au SIREN vide sans annonce est supprimée définitivement, les autres restent', function (): void {
    entrepriseAuSirenVide();
    $autre = Company::factory()->create();

    expect(Artisan::call(TACHE_SIREN_VIDE))->toBe(0)
        ->and(Company::withTrashed()->pluck('id')->all())->toBe([$autre->id])
        ->and(Artisan::all()[TACHE_SIREN_VIDE]->bilan()->traites)->toBe(1);
});

test('l\'entreprise au SIREN vide retirée est supprimée aussi', function (): void {
    entrepriseAuSirenVide()->delete();

    expect(Artisan::call(TACHE_SIREN_VIDE))->toBe(0)
        ->and(Company::withTrashed()->where('siren', '')->exists())->toBeFalse();
});

test('l\'entreprise au SIREN vide qui porte une annonce est gardée, et la tâche échoue', function (): void {
    $entreprise = entrepriseAuSirenVide();
    BodaccAnnouncement::query()->create([
        'company_id' => $entreprise->id,
        'siren' => '',
        'external_id' => 'annonce-du-siren-vide',
        'is_collective_procedure' => true,
    ]);

    expect(Artisan::call(TACHE_SIREN_VIDE))->toBe(1)
        ->and(Company::withTrashed()->where('siren', '')->exists())->toBeTrue()
        ->and(BodaccAnnouncement::query()->where('company_id', $entreprise->id)->exists())->toBeTrue()
        ->and(Artisan::all()[TACHE_SIREN_VIDE]->bilan()->echecs)->toBe(1);
});

test('la tâche est hors de toute chaîne', function (): void {
    expect(Artisan::all()[TACHE_SIREN_VIDE]->chaine())->toBeNull();
});
