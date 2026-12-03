<?php

use App\Domaines\Scores\Regles\MarqueFragile;
use App\Domaines\Scores\Regles\Valorisation\Coefficients;
use App\Domaines\Scores\Regles\Valorisation\EntrepriseValorisee;
use App\Domaines\Scores\Regles\Valorisation\Estimation;
use App\Domaines\Scores\Regles\Valorisation\Valorisation;
use App\Models\FinancialData;
use App\Services\NafService;
use App\Support\TrancheEffectif;
use Carbon\CarbonImmutable;

/*
 * La valorisation d'une cible ou d'un vendeur (ADR-016) : une fourchette sur la meilleure base disponible, comptes
 * récents, comptes anciens, puis effectif × secteur, une seule base, « non estimable » sans aucune. Secteur 62.01Z : multiple de
 * CA 1,5, qualité des actifs 0,85, prix par employé 100 000 €.
 */

const JOUR_DE_LA_VALORISATION = '2026-12-03';

/**
 * Un exercice clos le `$cloture`, sans aucune donnée sauf ce que `$remplace` donne.
 *
 * @param  array<string, mixed>  $remplace
 */
function unExerciceValorise(string $cloture, array $remplace = []): FinancialData
{
    return new FinancialData($remplace + ['fiscal_year' => (int) substr($cloture, 0, 4), 'fiscal_year_end' => $cloture]);
}

/**
 * Une entreprise saine du secteur 62.01Z, sans difficulté, comptes et tranche inconnus sauf ce que `$remplace` donne.
 *
 * @param  array<string, mixed>  $remplace
 */
function uneEntrepriseAValoriser(array $remplace = []): EntrepriseValorisee
{
    return new EntrepriseValorisee(...$remplace + ['codeNaf' => '62.01Z', 'sante' => 'healthy', 'tranche' => null, 'raisons' => 0, 'exercices' => []]);
}

/**
 * @param  array<string, mixed>  $remplace
 */
/**
 * Les codes de tranche connus de `TrancheEffectif`, dans leur ordre.
 *
 * @return list<string>
 */
function lesCodesDeTranche(): array
{
    return array_map('strval', array_keys((new ReflectionClassConstant(TrancheEffectif::class, 'HEADCOUNTS'))->getValue()));
}

function laValorisation(array $remplace = []): Estimation
{
    return Valorisation::estimer(uneEntrepriseAValoriser($remplace), CarbonImmutable::parse(JOUR_DE_LA_VALORISATION), resolve(NafService::class));
}

test('des comptes récents avec CA et résultat : CA × multiple du secteur, ajusté, fourchette de 25 %, confiance haute', function (): void {
    $estimation = laValorisation(['exercices' => [
        unExerciceValorise('2025-12-31', ['revenue' => 1_000_000, 'profit' => 100_000]),
        unExerciceValorise('2024-12-31', ['revenue' => 1_000_000, 'profit' => 50_000]),
    ]]);

    // 1 000 000 × 1,5 × santé 1,0 × rentabilité 1,10 (marge de 10 %) × croissance 1,0 × difficultés 1,0.
    expect($estimation->base)->toBe(Valorisation::COMPTES_RECENTS)
        ->and([$estimation->min, $estimation->mediane, $estimation->max])->toBe([1_237_500, 1_650_000, 2_062_500])
        ->and($estimation->confiance)->toBe('high')
        ->and($estimation->methodes)->toBe(['multiples_ca'])
        ->and($estimation->explication)->toContain('Comptes récents (exercice clos le 2025-12-31)')
        ->and($estimation->explication)->toContain('1 000 000 €')
        ->and($estimation->details)->toMatchArray(['exercice_clos_le' => '2025-12-31', 'chiffre_affaires' => 1_000_000, 'multiple_sectoriel' => 1.5, 'coefficient_age' => 1.0, 'plafonnee' => false]);
});

test('une seule base : le dernier exercice sert, jamais une moyenne avec le précédent', function (): void {
    $seul = laValorisation(['exercices' => [unExerciceValorise('2025-12-31', ['revenue' => 1_000_000, 'profit' => 100_000])]]);
    $deux = laValorisation(['exercices' => [
        unExerciceValorise('2024-12-31', ['revenue' => 1_000_000, 'profit' => 800_000]),
        unExerciceValorise('2025-12-31', ['revenue' => 1_000_000, 'profit' => 100_000]),
    ]]);

    expect($deux->mediane)->toBe($seul->mediane)
        ->and($deux->methodes)->toBe(['multiples_ca']);
});

test('la rentabilité, la croissance, la santé et les difficultés ajustent la valeur', function (): void {
    $exercices = [
        unExerciceValorise('2025-12-31', ['revenue' => 1_200_000, 'profit' => 24_000]),
        unExerciceValorise('2024-12-31', ['revenue' => 1_000_000, 'profit' => 24_000]),
    ];

    $estimation = laValorisation(['exercices' => $exercices, 'sante' => 'judicial_recovery', 'raisons' => 2]);

    // 1 200 000 × 1,5 × santé 0,40 × rentabilité 1,0 (marge de 2 %) × croissance 1,10 (+20 %) × difficultés 0,90.
    expect($estimation->mediane)->toBe(712_800)
        ->and($estimation->details)->toMatchArray(['coefficient_sante' => 0.40, 'ajustement_rentabilite' => 1.0, 'ajustement_croissance' => 1.10, 'ajustement_difficultes' => 0.90]);
});

test('la rentabilité se lit à la marge nette du dernier exercice', function (?int $resultat, float $coefficient): void {
    expect(Coefficients::rentabilite($resultat, 1_000_000))->toBe($coefficient);
})->with([
    'résultat inconnu' => [null, 0.90],
    'déficit' => [-1, 0.85],
    'résultat nul' => [0, 0.85],
    'marge de 2 %' => [20_000, 1.0],
    'marge de 3 %' => [30_000, 1.05],
    'marge de 6 %' => [60_000, 1.10],
    'marge de 11 %' => [110_000, 1.15],
    'marge de 16 %' => [160_000, 1.20],
]);

test('la croissance se lit au CA du dernier exercice et du précédent', function (?int $precedent, float $coefficient): void {
    expect(Coefficients::croissance(1_000_000, $precedent))->toBe($coefficient);
})->with([
    'pas d\'exercice précédent' => [null, 1.0],
    'précédent sans CA' => [0, 1.0],
    '+25 %' => [800_000, 1.15],
    '+11 %' => [900_000, 1.10],
    '+6 %' => [940_000, 1.05],
    'stable' => [1_000_000, 1.0],
    '-6 %' => [1_070_000, 0.95],
    '-12 %' => [1_150_000, 0.90],
]);

test('la santé donne sa part de valeur à chaque base', function (): void {
    expect(Coefficients::santeChiffreAffaires('liquidation'))->toBe(0.15)
        ->and(Coefficients::santeChiffreAffaires('in_difficulty'))->toBe(0.75)
        ->and(Coefficients::santeEffectif('collective_procedure'))->toBe(0.65)
        ->and(Coefficients::santeCapitaux('judicial_recovery'))->toBe(0.65);
});

test('sans difficulté connue, une entreprise est valorisée comme saine, sur chaque base (#604)', function (?string $sante): void {
    expect(Coefficients::santeChiffreAffaires($sante))->toBe(1.0)
        ->and(Coefficients::santeEffectif($sante))->toBe(1.0)
        ->and(Coefficients::santeCapitaux($sante))->toBe(1.0)
        ->and(laValorisation(['tranche' => '12', 'sante' => $sante])->mediane)->toBe(laValorisation(['tranche' => '12'])->mediane);
})->with([[MarqueFragile::INCONNUE], [null]]);

test('cinq pour cent de moins par raison de difficulté, vingt-cinq au plus', function (): void {
    expect(Coefficients::difficultes(0))->toBe(1.0)
        ->and(Coefficients::difficultes(2))->toBe(0.90)
        ->and(Coefficients::difficultes(5))->toBe(0.75)
        ->and(Coefficients::difficultes(9))->toBe(0.75);
});

test('sans CA exploitable, les capitaux propres positifs × la qualité des actifs, fourchette de 30 %, confiance moyenne', function (): void {
    $estimation = laValorisation(['exercices' => [unExerciceValorise('2025-12-31', ['equity' => 400_000])]]);

    // 400 000 × qualité 0,85 × part récupérable 1,0.
    expect($estimation->base)->toBe(Valorisation::COMPTES_RECENTS)
        ->and([$estimation->min, $estimation->mediane, $estimation->max])->toBe([238_000, 340_000, 442_000])
        ->and($estimation->confiance)->toBe('medium')
        ->and($estimation->methodes)->toBe(['patrimoniale'])
        ->and($estimation->details)->toMatchArray(['capitaux_propres' => 400_000, 'qualite_actifs' => 0.85]);
});

test('des capitaux propres négatifs ou nuls ne font pas une base', function (?int $capitaux): void {
    expect(laValorisation(['exercices' => [unExerciceValorise('2025-12-31', ['equity' => $capitaux])]])->base)->toBe(Valorisation::AUCUNE);
})->with([[-1], [0], [null]]);

test('un CA sous 10 000 € ou au-dessus d\'un milliard n\'est pas une base : les capitaux propres prennent le relais', function (int $chiffreAffaires): void {
    $estimation = laValorisation(['exercices' => [unExerciceValorise('2025-12-31', ['revenue' => $chiffreAffaires, 'equity' => 400_000])]]);

    expect($estimation->methodes)->toBe(['patrimoniale'])
        ->and($estimation->mediane)->toBe(340_000);
})->with([[9_999], [1_000_000_001]]);

test('un CA partiel, sans résultat, donne des comptes récents de confiance moyenne', function (): void {
    $estimation = laValorisation(['exercices' => [unExerciceValorise('2025-12-31', ['revenue' => 1_000_000])]]);

    // Résultat inconnu : rentabilité 0,90.
    expect($estimation->base)->toBe(Valorisation::COMPTES_RECENTS)
        ->and($estimation->mediane)->toBe(1_350_000)
        ->and($estimation->confiance)->toBe('medium');
});

test('un exercice clos depuis plus de 24 mois donne des comptes anciens, avec le coefficient d\'âge du bilan', function (): void {
    $estimation = laValorisation(['exercices' => [unExerciceValorise('2022-12-31', ['revenue' => 1_000_000, 'profit' => 100_000])]]);

    // 1 000 000 × 1,5 × rentabilité 1,10 × âge 0,85 (quatre années civiles).
    expect($estimation->base)->toBe(Valorisation::COMPTES_ANCIENS)
        ->and([$estimation->min, $estimation->mediane, $estimation->max])->toBe([1_051_875, 1_402_500, 1_753_125])
        ->and($estimation->confiance)->toBe('medium')
        ->and($estimation->explication)->toContain('Comptes anciens')
        ->and($estimation->details['coefficient_age'])->toBe(0.85);
});

test('l\'exercice est récent quand il est clos depuis moins de 24 mois : le 4 décembre 2024 oui, le 3 non', function (): void {
    $exercice = fn (string $cloture): FinancialData => unExerciceValorise($cloture, ['revenue' => 1_000_000, 'profit' => 100_000]);

    expect(laValorisation(['exercices' => [$exercice('2024-12-04')]])->base)->toBe(Valorisation::COMPTES_RECENTS)
        ->and(laValorisation(['exercices' => [$exercice('2024-12-03')]])->base)->toBe(Valorisation::COMPTES_ANCIENS);
});

test('le coefficient d\'âge du bilan suit les années civiles écoulées', function (int $annees, float $coefficient): void {
    expect(Coefficients::ageDuBilan($annees))->toBe($coefficient);
})->with([[0, 1.0], [1, 1.0], [2, 0.95], [3, 0.90], [4, 0.85], [9, 0.85]]);

test('un exercice récent sans base laisse la place à un exercice plus ancien qui en donne une', function (): void {
    $estimation = laValorisation(['exercices' => [
        unExerciceValorise('2025-12-31'),
        unExerciceValorise('2022-12-31', ['revenue' => 1_000_000, 'profit' => 100_000]),
    ]]);

    expect($estimation->base)->toBe(Valorisation::COMPTES_ANCIENS)
        ->and($estimation->mediane)->toBe(1_402_500);
});

test('un exercice clos après le jour du calcul n\'est pas connu', function (): void {
    expect(laValorisation(['exercices' => [unExerciceValorise('2026-12-31', ['revenue' => 1_000_000, 'profit' => 100_000])]])->base)->toBe(Valorisation::AUCUNE);
});

test('la valeur est plafonnée à 500 M€ : aucune borne au-dessus du plafond', function (): void {
    $estimation = laValorisation(['exercices' => [unExerciceValorise('2025-12-31', ['revenue' => 900_000_000, 'profit' => 90_000_000])]]);

    expect([$estimation->min, $estimation->mediane, $estimation->max])->toBe([375_000_000, 500_000_000, 500_000_000])
        ->and($estimation->details['plafonnee'])->toBeTrue()
        ->and($estimation->explication)->toContain('plafonnée à 500 000 000 €');
});

test('sans comptes, l\'effectif de la tranche × le prix par employé, fourchette aux bornes de la tranche, confiance faible', function (): void {
    $estimation = laValorisation(['tranche' => '12']);

    // 20 à 49 salariés, 35 en valeur approchée, 100 000 € par employé, santé 1,0.
    expect($estimation->base)->toBe(Valorisation::EFFECTIF)
        ->and([$estimation->min, $estimation->mediane, $estimation->max])->toBe([2_000_000, 3_500_000, 4_900_000])
        ->and($estimation->confiance)->toBe('low')
        ->and($estimation->methodes)->toBe(['multiples_effectifs'])
        ->and($estimation->explication)->toContain('20 à 49 salariés')
        ->and($estimation->details)->toMatchArray(['tranche' => '12', 'effectif_approche' => 35, 'borne_basse' => 20, 'borne_haute' => 49, 'prix_par_employe' => 100_000]);
});

test('la base effectif ajuste la santé et les difficultés, et plafonne à 500 M€', function (): void {
    $enDifficulte = laValorisation(['tranche' => '12', 'sante' => 'collective_procedure', 'raisons' => 2]);
    $grande = laValorisation(['tranche' => '53']);

    // 35 × 100 000 × 0,65 × 0,90.
    expect($enDifficulte->mediane)->toBe(2_047_500)
        ->and([$grande->min, $grande->mediane, $grande->max])->toBe([500_000_000, 500_000_000, 500_000_000]);
});

test('l\'effectif approché reste dans sa tranche : 200 à 249 salariés vaut 249, non 300', function (): void {
    $estimation = laValorisation(['tranche' => '31']);

    expect($estimation->details['effectif_approche'])->toBe(249)
        ->and($estimation->min)->toBeLessThanOrEqual($estimation->mediane)
        ->and($estimation->mediane)->toBeLessThanOrEqual($estimation->max);
});

test('les bornes des tranches se suivent, sans trou ni recouvrement', function (): void {
    $bornes = array_values(array_filter(array_map(TrancheEffectif::bornes(...), lesCodesDeTranche())));

    foreach ($bornes as $rang => [$bas, $haut]) {
        expect($haut)->toBeGreaterThanOrEqual($bas);

        if (isset($bornes[$rang + 1])) {
            expect($bornes[$rang + 1][0])->toBe($haut + 1);
        }
    }
});

test('une tranche a des bornes si et seulement si son effectif est déclaré, et ses bornes sont celles de son libellé', function (): void {
    foreach (lesCodesDeTranche() as $code) {
        $bornes = TrancheEffectif::bornes($code);

        expect($bornes !== null)->toBe(TrancheEffectif::hasDeclaredStaff($code));

        if ($bornes !== null && $code !== '53') {
            expect(str_replace(' ', '', (string) TrancheEffectif::label($code)))->toContain((string) $bornes[1]);
        }
    }
});

test('une tranche inconnue, NN, 00 ou hors liste n\'est pas un effectif connu : sans comptes, non estimable', function (?string $tranche): void {
    $estimation = laValorisation(['tranche' => $tranche]);

    expect($estimation->base)->toBe(Valorisation::AUCUNE)
        ->and($estimation->mediane)->toBeNull();
})->with([[null], [''], ['NN'], ['00'], ['99']]);

test('sans aucune base : non estimable, médiane vide, aucune méthode', function (): void {
    $estimation = laValorisation();

    expect($estimation->base)->toBe('aucune')
        ->and([$estimation->min, $estimation->mediane, $estimation->max])->toBe([null, null, null])
        ->and($estimation->methodes)->toBe([])
        ->and($estimation->explication)->toBe('Non estimable : ni comptes ni effectif connus.');
});

test('les comptes l\'emportent sur l\'effectif, même quand la tranche donnerait plus', function (): void {
    $estimation = laValorisation(['tranche' => '42', 'exercices' => [unExerciceValorise('2025-12-31', ['revenue' => 100_000, 'profit' => 10_000])]]);

    // 100 000 × 1,5 × rentabilité 1,10 : l'effectif aurait donné cent fois plus.
    expect($estimation->base)->toBe(Valorisation::COMPTES_RECENTS)
        ->and($estimation->mediane)->toBe(165_000);
});

test('aucun malus de liquidité ni d\'endettement : les ratios ne sont pas lus (R39)', function (): void {
    $sans = laValorisation(['exercices' => [unExerciceValorise('2025-12-31', ['revenue' => 1_000_000, 'profit' => 30_000])]]);
    $avec = laValorisation(['exercices' => [unExerciceValorise('2025-12-31', ['revenue' => 1_000_000, 'profit' => 30_000, 'liquidity_ratio' => 0.1, 'debt_ratio' => 0.95])]]);

    // 1 000 000 × 1,5 × rentabilité 1,05 : la base comptes est lue, ratios compris.
    expect($avec->base)->toBe(Valorisation::COMPTES_RECENTS)
        ->and($avec->mediane)->toBe($sans->mediane)->toBe(1_575_000);
});

test('aucun bonus des marchés publics : la règle ne reçoit rien d\'eux (R67)', function (): void {
    $parametres = array_map(fn (ReflectionParameter $parametre): string => $parametre->getName(), (new ReflectionClass(EntrepriseValorisee::class))->getConstructor()->getParameters());

    expect($parametres)->toBe(['codeNaf', 'sante', 'tranche', 'raisons', 'exercices']);
});
