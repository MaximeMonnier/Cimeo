<?php

use App\Models\Company;
use App\Models\OpportunityScore;
use App\Models\TacheAvancement;
use App\Models\VendeurPotentiel;
use App\Support\CacheKeys;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

/*
 * `scores:recalculer-niveaux` réécrit le niveau stocké depuis le score, quand les bornes de `NiveauOpportunite` ont
 * bougé : les scores restent justes, seul le niveau est périmé.
 */
uses(RefreshDatabase::class);

function unScoreDeNiveau(int $score, string $niveau): OpportunityScore
{
    return OpportunityScore::factory()->create([
        'company_id' => Company::factory()->create()->id, 'score' => $score, 'level' => $niveau,
        'calculated_at' => '2026-12-01 08:00:00',
    ]);
}

function lancerLeRecalculDesNiveaux(): string
{
    Artisan::call('scores:recalculer-niveaux');

    return Artisan::output();
}

test('le niveau est réécrit depuis le score, aux bornes de NiveauOpportunite', function (int $score, string $niveau): void {
    $ligne = unScoreDeNiveau($score, 'a_reclasser');

    lancerLeRecalculDesNiveaux();

    expect($ligne->fresh()->level)->toBe($niveau);
})->with([
    '54' => [54, 'low'],
    '55' => [55, 'medium'],
    '64' => [64, 'medium'],
    '65' => [65, 'good'],
    '74' => [74, 'good'],
    '75' => [75, 'excellent'],
    '100' => [100, 'excellent'],
    '0' => [0, 'low'],
]);

test('seuls les niveaux faux sont réécrits, et la date du calcul n\'est pas touchée', function (): void {
    $juste = unScoreDeNiveau(80, 'excellent');
    $faux = unScoreDeNiveau(80, 'good');
    $juste->forceFill(['updated_at' => '2026-12-01 08:00:00'])->saveQuietly();
    $generation = CacheKeys::generationScores();
    Cache::put(CacheKeys::DASHBOARD_STATS, 'périmé');

    $sortie = lancerLeRecalculDesNiveaux();

    expect($sortie)->toContain('niveaux réécrits : 1')
        ->and(Cache::has(CacheKeys::DASHBOARD_STATS))->toBeFalse()
        ->and($faux->fresh()->level)->toBe('excellent')
        ->and($faux->fresh()->calculated_at->toDateTimeString())->toBe('2026-12-01 08:00:00')
        ->and($faux->fresh()->score)->toBe(80)
        ->and($juste->fresh()->updated_at->toDateTimeString())->toBe('2026-12-01 08:00:00')
        ->and(CacheKeys::generationScores())->toBeGreaterThan($generation);
});

test('rien à reclasser : rien n\'est écrit et le cache des scores reste', function (): void {
    unScoreDeNiveau(80, 'excellent');
    unScoreDeNiveau(30, 'low');
    $generation = CacheKeys::generationScores();

    $sortie = lancerLeRecalculDesNiveaux();

    expect($sortie)->toContain('niveaux réécrits : 0')
        ->and(CacheKeys::generationScores())->toBe($generation);
});

test('vendeur_potentiels n\'est pas touchée', function (): void {
    VendeurPotentiel::query()->create(['siren' => '552100554', 'opportunity_score' => 80, 'opportunity_level' => 'low']);
    unScoreDeNiveau(80, 'low');

    lancerLeRecalculDesNiveaux();

    expect(VendeurPotentiel::query()->where('siren', '552100554')->value('opportunity_level'))->toBe('low');
});

test('lots par clé sans score sauté (R41)', function (): void {
    // Trois lots de 1000 : un parcours par décalage sur une sélection qui rétrécit en sauterait.
    $entreprises = [];

    for ($i = 1; $i <= 2001; $i++) {
        $entreprises[] = ['siren' => (string) (500_000_000 + $i), 'name' => "Cible {$i}", 'is_target' => true];
    }

    foreach (array_chunk($entreprises, 500) as $lot) {
        Company::query()->insert($lot);
    }

    $scores = Company::query()->pluck('id')->map(fn (int $id): array => [
        'company_id' => $id, 'score' => 90, 'level' => 'low', 'confidence' => 'low', 'criteria_details' => '{}',
        'recommendation' => 'ancien', 'calculated_at' => '2026-12-01 00:00:00',
    ])->all();

    foreach (array_chunk($scores, 500) as $lot) {
        OpportunityScore::query()->toBase()->insert($lot);
    }

    $sortie = lancerLeRecalculDesNiveaux();

    expect($sortie)->toContain('niveaux réécrits : 2001')
        ->and(OpportunityScore::query()->where('level', 'excellent')->count())->toBe(2001)
        ->and(TacheAvancement::query()->where('tache', 'scores:recalculer-niveaux')->value('position'))->toBeNull();
});
