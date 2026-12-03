<?php

use App\Domaines\Commun\Comparaison\Banc;
use App\Domaines\Commun\Comparaison\Rapport;
use App\Domaines\Scores\Comparaison\ComparaisonReprise;
use App\Models\Company;
use App\Models\OpportunityScore;
use App\Models\ProcedureTimeline;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;

/*
 * Comparaison, entreprise par entreprise, de la ligne que l'ancien calcul a écrite à celle que le nouveau écrirait
 * (ADR-011, ADR-016) : lancée avant la bascule par `domaines:comparer reprise`, rien ne reste en base.
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    Date::setTestNow('2026-12-03 10:00:00');
    CarbonImmutable::setTestNow('2026-12-03 10:00:00');
});

afterEach(function (): void {
    Date::setTestNow();
    CarbonImmutable::setTestNow();
});

/**
 * Une cible notée par l'ancien calcul : tranche inconnue lue « aucun employé » (5 points), fraîcheur figée, score 70.
 *
 * @param  array<string, mixed>  $entreprise
 */
function uneCibleDeLAncienCalcul(array $entreprise = []): Company
{
    $cible = Company::factory()->create($entreprise + [
        'is_target' => true, 'naf_code' => '47.11Z', 'health_status' => 'judicial_recovery', 'tranche_effectif' => null,
        'effectifs' => 0, 'procedure_date' => null,
    ]);
    ProcedureTimeline::query()->create(['company_id' => $cible->id, 'event_type' => 'judgment_date', 'event_date' => '2026-09-10']);
    OpportunityScore::query()->create([
        'company_id' => $cible->id, 'score' => 70, 'level' => 'good', 'confidence' => 'medium', 'recommendation' => 'ancien',
        'criteria_details' => [
            'Attractivité du secteur' => ['score' => 18, 'max' => 30, 'details' => 'ancien'],
            'Taille de l\'entreprise' => ['score' => 5, 'max' => 20, 'details' => '0 employés - Aucun employé'],
            'Statut de santé' => ['score' => 25, 'max' => 25, 'details' => 'ancien'],
            'Fraîcheur de la procédure' => ['score' => 15, 'max' => 15, 'details' => 'ancien'],
            'Gravité des difficultés' => ['score' => 10, 'max' => 10, 'details' => 'ancien'],
        ],
        'calculated_at' => '2026-12-01 00:00:00',
    ]);

    return $cible;
}

function comparerLaReprise(int $echantillon = 10): Rapport
{
    return app(Banc::class)->comparer(app(ComparaisonReprise::class), $echantillon, 5);
}

test('la comparaison de la reprise est inscrite', function (): void {
    expect(config('comparaison.domaines.reprise'))->toBe(ComparaisonReprise::class);

    $cible = uneCibleDeLAncienCalcul();
    Artisan::call('domaines:comparer', ['domaine' => 'reprise', '--echantillon' => 5]);
    $sortie = Artisan::output();

    expect($sortie)->toContain('points_taille')
        ->and($sortie)->toContain("points_taille · clé {$cible->id} : ancien « 5 », nouveau « 10 »")
        ->and($sortie)->toContain('Clés en erreur : 0');
});

test('l\'échantillon est pris parmi les scores de l\'ancien calcul, borné', function (): void {
    foreach (range(1, 3) as $rang) {
        uneCibleDeLAncienCalcul();
    }

    expect(app(ComparaisonReprise::class)->cles(10))->toHaveCount(3)
        ->and(app(ComparaisonReprise::class)->cles(2))->toHaveCount(2);
});

test('la note, le niveau et les points de chaque critère de l\'ancien calcul sont comparés, écart par colonne', function (): void {
    $cible = uneCibleDeLAncienCalcul();

    $colonnes = comparerLaReprise()->colonnes();

    // Taille : tranche inconnue, 10 points au lieu de 5 ; fraîcheur : 2 mois et demi, 15 points ; difficultés : aucune raison, 5 au lieu de 10.
    expect($colonnes['points_taille']['exemples'][0])->toBe([$cible->id, '5', '10'])
        ->and($colonnes['points_difficultes']['exemples'][0])->toBe([$cible->id, '10', '5'])
        ->and($colonnes['points_secteur'])->toMatchArray(['identiques' => 1, 'differents' => 0])
        ->and($colonnes['points_sante'])->toMatchArray(['identiques' => 1, 'differents' => 0])
        ->and($colonnes['points_fraicheur'])->toMatchArray(['identiques' => 1, 'differents' => 0])
        ->and($colonnes['score']['exemples'][0][0])->toBe($cible->id)
        ->and($colonnes['score']['exemples'][0][1])->toBe('70')
        ->and($colonnes['dans_les_scores'])->toMatchArray(['identiques' => 1, 'differents' => 0]);
});

test('le score d\'une entreprise qui n\'est plus cible est signalé comme retiré', function (): void {
    $cible = uneCibleDeLAncienCalcul(['is_target' => false]);

    $colonnes = comparerLaReprise()->colonnes();

    expect($colonnes['dans_les_scores']['exemples'][0])->toBe([$cible->id, '1', '0'])
        ->and($colonnes['score']['exemples'][0])->toBe([$cible->id, '70', null]);
});

test('la comparaison n\'écrit rien en base', function (): void {
    $cible = uneCibleDeLAncienCalcul();
    $ancienne = uneCibleDeLAncienCalcul(['is_target' => false]);

    comparerLaReprise();

    expect(OpportunityScore::query()->orderBy('company_id')->pluck('score', 'company_id')->all())->toBe([$cible->id => 70, $ancienne->id => 70])
        ->and(OpportunityScore::query()->whereNotNull('empreinte')->count())->toBe(0)
        ->and(OpportunityScore::query()->where('recommendation', 'ancien')->count())->toBe(2);
});
