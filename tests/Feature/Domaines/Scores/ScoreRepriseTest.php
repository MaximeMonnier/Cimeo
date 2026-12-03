<?php

use App\Domaines\Scores\Regles\Reprise\EntrepriseReprise;
use App\Domaines\Scores\Regles\Reprise\Fraicheur;
use App\Domaines\Scores\Regles\ScoreReprise;
use App\Services\NafService;
use App\Support\NiveauOpportunite;
use Carbon\CarbonImmutable;

/*
 * Le score reprise des cibles (ADR-016) : les cinq critères et leurs points de l'ancien barème, trois lectures
 * qui changent (taille en tranche, fraîcheur en mois entiers, « aucune raison identifiée » vaut « inconnu »).
 */

const JOUR_DE_LA_REPRISE = '2026-12-03';

/**
 * Une cible dont chaque critère vaut son palier du milieu, sauf ce que `$remplace` change.
 *
 * @param  array<string, mixed>  $remplace
 */
function uneCibleDeLaReprise(array $remplace = []): EntrepriseReprise
{
    return new EntrepriseReprise(...$remplace + [
        'codeNaf' => '47.11Z', 'sante' => 'collective_procedure', 'tranche' => '11',
        'dernierEvenement' => CarbonImmutable::parse('2026-08-01'), 'timeline' => true,
        'raisons' => 1, 'raisonsGraves' => 0, 'aDesComptes' => true,
    ]);
}

/**
 * @param  array<string, mixed>  $remplace
 */
function laNoteDeLaReprise(array $remplace = []): App\Domaines\Scores\Regles\NoteReprise
{
    return ScoreReprise::noter(uneCibleDeLaReprise($remplace), CarbonImmutable::parse(JOUR_DE_LA_REPRISE), resolve(NafService::class));
}

test('le barème pèse secteur 30, santé 25, taille 20, fraîcheur 15, difficultés 10', function (): void {
    $maxima = array_map(fn (array $critere): int => $critere['max'], laNoteDeLaReprise()->criteres);

    expect($maxima)->toBe([
        'Attractivité du secteur' => 30, 'Taille de l\'entreprise' => 20, 'Statut de santé' => 25,
        'Fraîcheur de la procédure' => 15, 'Gravité des difficultés' => 10,
    ]);
});

test('la taille se lit en tranche : inconnue à 10, aucun employé à 5', function (?string $tranche, int $points, string $libelle): void {
    $taille = laNoteDeLaReprise(['tranche' => $tranche])->criteres['Taille de l\'entreprise'];

    expect($taille['score'])->toBe($points)
        ->and($taille['details'])->toBe($libelle);
})->with([
    'tranche absente' => [null, 10, 'Effectifs inconnus'],
    'tranche vide' => ['', 10, 'Effectifs inconnus'],
    'tranche hors liste' => ['99', 10, 'Effectifs inconnus'],
    'tranche 00' => ['00', 5, '0 salarié - Aucun employé'],
    'unité non employeuse ou non déclarée' => ['NN', 10, 'Effectifs inconnus'],
    '1 ou 2 salariés' => ['01', 12, '1 ou 2 salariés - TPE (1-5 employés)'],
    '3 à 5 salariés' => ['02', 12, '3 à 5 salariés - TPE (1-5 employés)'],
    '6 à 9 salariés' => ['03', 16, '6 à 9 salariés - Petite équipe (6-9)'],
    '10 à 19 salariés' => ['11', 20, '10 à 19 salariés - Sweet spot (10-20) ⭐'],
    '20 à 49 salariés' => ['12', 19, '20 à 49 salariés - PME (21-50)'],
    '50 à 99 salariés' => ['21', 15, '50 à 99 salariés - Moyenne entreprise (51-100)'],
    '100 à 199 salariés' => ['22', 12, '100 à 199 salariés - Grande PME (101-250)'],
    '200 à 249 salariés' => ['31', 12, '200 à 249 salariés - Grande PME (101-250)'],
    '250 à 499 salariés' => ['32', 8, '250 à 499 salariés - Trop grande (250+)'],
    '10 000 salariés et plus' => ['53', 8, '10 000 salariés et plus - Trop grande (250+)'],
]);

test('« aucune raison identifiée » vaut inconnu : 5 points sur 10, sous une seule raison', function (): void {
    $aucune = laNoteDeLaReprise(['raisons' => 0])->criteres['Gravité des difficultés'];
    $une = laNoteDeLaReprise(['raisons' => 1])->criteres['Gravité des difficultés'];

    expect($aucune)->toBe(['score' => 5, 'max' => 10, 'details' => '0 raison(s) - Aucune raison identifiée (inconnu)'])
        ->and($une['score'])->toBe(9);
});

test('les difficultés suivent les paliers du nombre de raisons, et une raison grave en retire deux points chacune', function (int $raisons, int $graves, int $points): void {
    expect(laNoteDeLaReprise(['raisons' => $raisons, 'raisonsGraves' => $graves])->criteres['Gravité des difficultés']['score'])->toBe($points);
})->with([
    '1 raison' => [1, 0, 9],
    '2 raisons' => [2, 0, 7],
    '3 raisons' => [3, 0, 5],
    '4 raisons' => [4, 0, 3],
    '5 raisons' => [5, 0, 3],
    '6 raisons' => [6, 0, 2],
    '1 raison grave' => [1, 1, 7],
    '3 raisons dont 1 grave' => [3, 1, 3],
    '3 raisons dont 2 graves' => [3, 2, 2],
    '6 raisons dont 1 grave, plancher' => [6, 1, 2],
]);

test('la fraîcheur se dit en mois entiers : « il y a 4 mois »', function (): void {
    $fraicheur = laNoteDeLaReprise(['dernierEvenement' => CarbonImmutable::parse('2026-08-03')])->criteres['Fraîcheur de la procédure'];

    expect($fraicheur)->toBe(['score' => 14, 'max' => 15, 'details' => 'Dernier événement il y a 4 mois - Récente (< 6 mois)']);
});

test('un événement d\'hier est à 0 mois, jamais à une fraction de mois (R44)', function (): void {
    expect(laNoteDeLaReprise(['dernierEvenement' => CarbonImmutable::parse('2026-12-02')])->criteres['Fraîcheur de la procédure']['details'])
        ->toBe('Dernier événement il y a 0 mois - Très récente (< 3 mois) ⭐');
});

test('la fraîcheur suit les paliers des mois écoulés', function (string $evenement, int $mois, int $points): void {
    $fraicheur = laNoteDeLaReprise(['dernierEvenement' => CarbonImmutable::parse($evenement)])->criteres['Fraîcheur de la procédure'];

    expect(Fraicheur::mois(CarbonImmutable::parse($evenement), CarbonImmutable::parse(JOUR_DE_LA_REPRISE)))->toBe($mois)
        ->and($fraicheur['score'])->toBe($points);
})->with([
    'veille de 3 mois' => ['2026-09-04', 2, 15],
    '3 mois' => ['2026-09-03', 3, 14],
    '6 mois' => ['2026-06-03', 6, 12],
    '12 mois' => ['2025-12-03', 12, 10],
    '18 mois' => ['2025-06-03', 18, 8],
    '24 mois' => ['2024-12-03', 24, 6],
    '36 mois' => ['2023-12-03', 36, 4],
]);

test('un événement postérieur au jour du calcul vaut 0 mois', function (): void {
    expect(Fraicheur::mois(CarbonImmutable::parse('2027-01-15'), CarbonImmutable::parse(JOUR_DE_LA_REPRISE)))->toBe(0);
});

test('sans événement, la fraîcheur vaut 5 points', function (): void {
    expect(laNoteDeLaReprise(['dernierEvenement' => null, 'timeline' => false])->criteres['Fraîcheur de la procédure'])
        ->toBe(['score' => 5, 'max' => 15, 'details' => 'Aucune timeline disponible']);
});

test('la fraîcheur d\'une même procédure décroît avec le temps seul', function (): void {
    $evenement = CarbonImmutable::parse('2026-10-01');
    $cible = uneCibleDeLaReprise(['dernierEvenement' => $evenement]);
    $naf = resolve(NafService::class);

    $mois = fn (string $jour): ?int => ScoreReprise::moisDepuisLEvenement($cible, CarbonImmutable::parse($jour));

    expect($mois('2026-12-03'))->toBe(2)
        ->and($mois('2027-01-03'))->toBe(3)
        ->and(ScoreReprise::noter($cible, CarbonImmutable::parse('2026-12-03'), $naf)->criteres['Fraîcheur de la procédure']['score'])->toBe(15)
        ->and(ScoreReprise::noter($cible, CarbonImmutable::parse('2027-01-03'), $naf)->criteres['Fraîcheur de la procédure']['score'])->toBe(14)
        ->and(ScoreReprise::moisDepuisLEvenement(uneCibleDeLaReprise(['dernierEvenement' => null]), CarbonImmutable::parse('2027-01-03')))->toBeNull();
});

test('le secteur vient de NafService, 15 points sans code NAF', function (): void {
    $naf = resolve(NafService::class);

    expect(laNoteDeLaReprise(['codeNaf' => '62.01Z'])->criteres['Attractivité du secteur'])
        ->toBe(['score' => $naf->scoreValue('62.01Z'), 'max' => 30, 'details' => $naf->shortLabel('62.01Z').' (NAF 62)'])
        ->and(laNoteDeLaReprise(['codeNaf' => null])->criteres['Attractivité du secteur'])
        ->toBe(['score' => 15, 'max' => 30, 'details' => 'Secteur non renseigné'])
        ->and(laNoteDeLaReprise(['codeNaf' => ' '])->criteres['Attractivité du secteur']['score'])->toBe(15);
});

test('la santé suit les points de chaque statut, 10 pour un statut inconnu', function (?string $sante, int $points): void {
    expect(laNoteDeLaReprise(['sante' => $sante])->criteres['Statut de santé']['score'])->toBe($points);
})->with([
    'redressement' => ['judicial_recovery', 25],
    'procédure collective' => ['collective_procedure', 20],
    'en difficulté' => ['in_difficulty', 18],
    'liquidation' => ['liquidation', 12],
    'saine' => ['healthy', 25],
    'inconnue' => ['unknown', 10],
    'absente' => [null, 10],
    'hors liste' => ['safeguard', 10],
]);

test('la note additionne les critères sur 100 et en tire le niveau de NiveauOpportunite', function (): void {
    // Secteur 15 (sans NAF) + taille 20 + santé 25 + fraîcheur 15 + difficultés 9 = 84.
    $note = laNoteDeLaReprise(['codeNaf' => null, 'tranche' => '11', 'sante' => 'judicial_recovery', 'dernierEvenement' => CarbonImmutable::parse('2026-12-01'), 'raisons' => 1]);

    expect($note->score)->toBe(84)
        ->and($note->niveau)->toBe('excellent');
});

test('une cible sans NAF, au plus bas sur les autres critères, est notée 38 et classée faible', function (): void {
    // Secteur 15 (sans NAF) + taille 5 + santé 12 + fraîcheur 4 + difficultés 2 = 38 sur 100.
    $note = laNoteDeLaReprise([
        'codeNaf' => null, 'sante' => 'liquidation', 'tranche' => '00',
        'dernierEvenement' => CarbonImmutable::parse('2020-01-01'), 'raisons' => 6,
    ]);

    expect($note->score)->toBe(38)
        ->and($note->niveau)->toBe(NiveauOpportunite::fromScore(38))
        ->and($note->niveau)->toBe('low');
});

test('la confiance compte les données connues : 4 ou plus haute, 3 moyenne, sinon basse', function (array $remplace, string $confiance): void {
    expect(laNoteDeLaReprise($remplace)->confiance)->toBe($confiance);
})->with([
    'cinq données' => [[], 'high'],
    'quatre données' => [['tranche' => null], 'high'],
    'trois données' => [['tranche' => null, 'raisons' => 0], 'medium'],
    'deux données' => [['tranche' => null, 'raisons' => 0, 'timeline' => false], 'low'],
    'tranche 00 : pas de salarié déclaré' => [['tranche' => '00', 'raisons' => 0, 'timeline' => false], 'low'],
    'santé inconnue' => [['sante' => 'unknown', 'tranche' => null], 'medium'],
]);

test('la recommandation dit le niveau, les points forts et les points d\'attention', function (): void {
    $note = laNoteDeLaReprise(['sante' => 'judicial_recovery', 'tranche' => '11', 'raisons' => 6, 'dernierEvenement' => CarbonImmutable::parse('2020-01-01')]);

    expect($note->recommandation)->toContain('Points forts : taille de l\'entreprise, statut de santé.')
        ->toContain('Points d\'attention : fraîcheur de la procédure, gravité des difficultés.')
        ->toContain('Entreprise en redressement : potentiel de retournement si restructuration réussie.');
});

test('la recommandation d\'une liquidation parle d\'actifs, celle d\'un score bon sans comptes demande une analyse financière', function (): void {
    expect(laNoteDeLaReprise(['sante' => 'liquidation'])->recommandation)->toContain('Liquidation : reprise d\'actifs uniquement.');

    $bonSansComptes = laNoteDeLaReprise(['sante' => 'judicial_recovery', 'codeNaf' => '62.01Z', 'aDesComptes' => false]);
    $bonAvecComptes = laNoteDeLaReprise(['sante' => 'judicial_recovery', 'codeNaf' => '62.01Z', 'aDesComptes' => true]);
    $moyenSansComptes = laNoteDeLaReprise(['sante' => 'liquidation', 'codeNaf' => null, 'tranche' => '00', 'raisons' => 6, 'aDesComptes' => false]);

    expect($bonSansComptes->recommandation)->toContain('Analyse financière recommandée')
        ->and($bonAvecComptes->recommandation)->not->toContain('Analyse financière recommandée')
        ->and($moyenSansComptes->recommandation)->not->toContain('Analyse financière recommandée');
});
