<?php

use App\Domaines\Commun\Comparaison\Echantillon;
use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Tirage de l'échantillon d'une comparaison, commun aux domaines (ADR-011, « Banc de comparaison »).
 */
uses(RefreshDatabase::class);

test('le tirage ne prend que les entreprises désignées, au SIREN bien formé, et s\'arrête à sa taille', function (): void {
    $cibles = collect(['552100554', '732829320', '542051180'])
        ->map(fn (string $siren): int => Company::factory()->create(['siren' => $siren, 'is_target' => true])->id);
    Company::factory()->create(['siren' => '123456789', 'is_target' => true]);
    Company::factory()->create(['siren' => '', 'is_target' => true]);
    Company::factory()->create(['siren' => '443061841', 'is_target' => false]);

    $tous = Echantillon::tirer(Company::query()->where('is_target', true), 10);
    $deux = Echantillon::tirer(Company::query()->where('is_target', true), 2);

    expect($tous)->toEqualCanonicalizing($cibles->all())
        ->and($deux)->toHaveCount(2)
        ->and(array_diff($deux, $cibles->all()))->toBe([])
        ->and(Echantillon::tirer(Company::query(), 0))->toBe([]);
});

test('un SIREN mal formé tiré ne réduit pas l\'échantillon : un nouveau tirage comble le manque', function (): void {
    foreach (['123456780', '123456781', '123456783', '123456784', '123456789'] as $malForme) {
        Company::factory()->create(['siren' => $malForme]);
    }
    $bonne = Company::factory()->create(['siren' => '552100554']);

    expect(Echantillon::tirer(Company::query(), 1))->toBe([$bonne->id]);
});
