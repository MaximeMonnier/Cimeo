<?php

use App\Domaines\Procedures\Regles\Etat;
use App\Domaines\Scores\Regles\MarqueFragile;
use App\Models\FinancialData;

/**
 * La marque « fragile », valeur de `companies.health_status` (ADR-012, ADR-016).
 */
function exercice(?int $profit, ?int $capitauxPropres): FinancialData
{
    return new FinancialData(['profit' => $profit, 'equity' => $capitauxPropres]);
}

test('une procédure en cours se lit dans son type', function (?string $type, string $attendu): void {
    expect(MarqueFragile::sante(Etat::EN_COURS, $type, exercice(100, 100)))->toBe($attendu);
})->with([
    'liquidation' => [Etat::LIQUIDATION, MarqueFragile::LIQUIDATION],
    'redressement' => [Etat::REDRESSEMENT, MarqueFragile::REDRESSEMENT],
    'sauvegarde' => [Etat::SAUVEGARDE, MarqueFragile::PROCEDURE],
    'type inconnu' => [Etat::INCONNU, MarqueFragile::PROCEDURE],
    'sans type' => [null, MarqueFragile::PROCEDURE],
]);

test('un plan en cours, une perte ou des capitaux propres négatifs rendent l\'entreprise fragile', function (?string $etat, ?FinancialData $exercice): void {
    $sante = MarqueFragile::sante($etat, null, $exercice);

    expect($sante)->toBe(MarqueFragile::EN_DIFFICULTE)
        ->and(MarqueFragile::estFragile($sante))->toBeTrue();
})->with([
    'sous plan' => [Etat::SOUS_PLAN, null],
    'perte' => [null, fn () => exercice(-1, 500)],
    'capitaux propres négatifs' => [Etat::CLOSE, fn () => exercice(500, -1)],
]);

test('sans procédure, sans perte et sans exercice, aucune difficulté n\'est connue', function (?string $etat, ?FinancialData $exercice): void {
    $sante = MarqueFragile::sante($etat, null, $exercice);

    expect($sante)->toBe(MarqueFragile::INCONNUE)
        ->and(MarqueFragile::estFragile($sante))->toBeFalse();
})->with([
    'aucun exercice' => [null, null],
    'exercice sain' => [Etat::CLOSE, fn () => exercice(10, 10)],
    'exercice sans résultat ni capitaux' => [null, fn () => exercice(null, null)],
]);

test('une procédure en cours l\'emporte sur un exercice sain, et sur une perte', function (): void {
    expect(MarqueFragile::sante(Etat::EN_COURS, Etat::LIQUIDATION, exercice(-10, -10)))->toBe(MarqueFragile::LIQUIDATION);
});
