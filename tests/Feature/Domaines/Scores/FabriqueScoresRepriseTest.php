<?php

use App\Models\OpportunityScore;
use App\Support\NiveauOpportunite;

/*
 * La fabrique des scores reprise note aux bornes de `NiveauOpportunite` (R47) : elle écrivait le niveau d'après
 * ses propres bornes, 75 / 60 / 40, quand le code note à 75 / 65 / 55.
 */

test('la fabrique des scores reprise suit les bornes des niveaux', function (): void {
    $attendus = [54 => 'low', 55 => 'medium', 64 => 'medium', 65 => 'good', 74 => 'good', 75 => 'excellent'];

    foreach ($attendus as $score => $niveau) {
        expect(OpportunityScore::factory()->make(['score' => $score])->level)->toBe($niveau, "score {$score}");
    }

    // Chaque état tire ses scores dans la plage de son niveau, bornes comprises dans la plage affichée.
    for ($tirage = 0; $tirage < 100; $tirage++) {
        foreach (['excellent', 'good', 'low'] as $etat) {
            $ligne = OpportunityScore::factory()->{$etat}()->make();

            expect($ligne->level)->toBe($etat, "état {$etat}, score {$ligne->score}")
                ->and(NiveauOpportunite::fromScore($ligne->score))->toBe($etat);
        }

        $tiree = OpportunityScore::factory()->make();

        expect($tiree->level)->toBe(NiveauOpportunite::fromScore($tiree->score), "score {$tiree->score}");
    }
});

test('un niveau donné à la création n\'est pas écrasé par la fabrique', function (): void {
    expect(OpportunityScore::factory()->make(['score' => 80, 'level' => 'low'])->level)->toBe('low')
        ->and(OpportunityScore::factory()->good()->make(['level' => 'medium'])->level)->toBe('medium');
});

test('la fabrique écrit les critères sous les noms que le calcul écrit', function (): void {
    $detail = OpportunityScore::factory()->make()->criteria_details;

    expect(array_keys($detail))->toBe(['Attractivité du secteur', 'Statut de santé', 'Taille de l\'entreprise', 'Fraîcheur de la procédure', 'Gravité des difficultés'])
        ->and(array_keys($detail['Statut de santé']))->toBe(['score', 'max', 'details']);
});
