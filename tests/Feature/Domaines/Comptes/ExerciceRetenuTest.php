<?php

use App\Domaines\Commun\AppelsExternes\Economie\FichierDuJeu;
use App\Domaines\Comptes\Regles\ExerciceRetenu;
use App\Domaines\Comptes\Regles\LigneRatios;

/**
 * Lecture d'une ligne du jeu des ratios et choix d'un exercice par année (ADR-015, R38).
 */
const SIREN_EXERCICE = '552100554';
const SIREN_EXERCICE_AUTRE = '732829320';

/**
 * @param  array<string, mixed>  $remplace
 */
function ligneDuJeu(array $remplace = []): LigneRatios
{
    return LigneRatios::depuis($remplace + [
        'siren' => SIREN_EXERCICE,
        'date_cloture_exercice' => '2023-12-31',
        'chiffre_d_affaires' => 1_200_000,
        'ebe' => 150_000,
        'resultat_net' => 80_000,
        'confidentiality' => 'Public',
        'type_bilan' => 'C',
    ]);
}

test('la clôture la plus tardive d\'une année est gardée, les autres années aussi', function (): void {
    $retenus = ExerciceRetenu::retenir([
        ligneDuJeu(['date_cloture_exercice' => '2022-03-31']),
        ligneDuJeu(['date_cloture_exercice' => '2022-12-31']),
        ligneDuJeu(['date_cloture_exercice' => '2022-06-30']),
        ligneDuJeu(['date_cloture_exercice' => '2023-12-31']),
    ]);

    expect(array_keys($retenus))->toBe([SIREN_EXERCICE.'|2022', SIREN_EXERCICE.'|2023'])
        ->and($retenus[SIREN_EXERCICE.'|2022']->dateCloture->toDateString())->toBe('2022-12-31');
});

test('deux SIREN de la même année ne se mêlent pas', function (): void {
    $retenus = ExerciceRetenu::retenir([
        ligneDuJeu(),
        ligneDuJeu(['siren' => SIREN_EXERCICE_AUTRE, 'date_cloture_exercice' => '2023-06-30']),
    ]);

    expect(array_keys($retenus))->toBe([SIREN_EXERCICE.'|2023', SIREN_EXERCICE_AUTRE.'|2023']);
});

test('les comptes consolidés sont écartés, même seuls ou plus tardifs', function (): void {
    $retenus = ExerciceRetenu::retenir([
        ligneDuJeu(['type_bilan' => 'K', 'date_cloture_exercice' => '2023-12-31', 'chiffre_d_affaires' => 74_000_000_000]),
        ligneDuJeu(['date_cloture_exercice' => '2023-06-30']),
        ligneDuJeu(['siren' => SIREN_EXERCICE_AUTRE, 'type_bilan' => 'K']),
    ]);

    expect($retenus)->toHaveCount(1)
        ->and($retenus[SIREN_EXERCICE.'|2023']->chiffreAffaires)->toBe(1_200_000)
        ->and($retenus[SIREN_EXERCICE.'|2023']->dateCloture->toDateString())->toBe('2023-06-30');
});

test('à clôture égale, la première ligne lue est gardée', function (): void {
    $retenus = ExerciceRetenu::retenir([
        ligneDuJeu(['chiffre_d_affaires' => 1]),
        ligneDuJeu(['chiffre_d_affaires' => 2]),
    ]);

    expect($retenus[SIREN_EXERCICE.'|2023']->chiffreAffaires)->toBe(1);
});

test('un compte de résultat confidentiel n\'écrit ni chiffre d\'affaires ni EBE, mais garde le résultat net', function (string $confidentialite): void {
    $ligne = ligneDuJeu(['confidentiality' => $confidentialite, 'chiffre_d_affaires' => 0, 'ebe' => 0]);

    expect($ligne->chiffreAffaires)->toBeNull()
        ->and($ligne->ebe)->toBeNull()
        ->and($ligne->resultatNet)->toBe(80_000);
})->with(['Partiellement confidentiel', 'Partiellement confidentiel (RAPCAC)', 'Publication simplifiee']);

test('un résultat net à zéro d\'un compte confidentiel reste vide : il est le plus souvent retiré, non nul', function (string $confidentialite): void {
    $ligne = ligneDuJeu(['confidentiality' => $confidentialite, 'chiffre_d_affaires' => 0, 'ebe' => 0, 'resultat_net' => 0]);

    expect($ligne->resultatNet)->toBeNull();
})->with(['Partiellement confidentiel', 'Partiellement confidentiel (RAPCAC)', 'Publication simplifiee']);

test('un compte public garde un chiffre d\'affaires et un résultat net à zéro', function (): void {
    $ligne = ligneDuJeu(['chiffre_d_affaires' => 0, 'ebe' => 0, 'resultat_net' => 0]);

    expect($ligne->chiffreAffaires)->toBe(0)
        ->and($ligne->resultatNet)->toBe(0);
});

test('les montants se lisent en entier, texte du CSV comme nombre de l\'API, et un montant vide reste vide', function (): void {
    $depuisLeCsv = ligneDuJeu(['chiffre_d_affaires' => '74731000000', 'ebe' => '', 'resultat_net' => '-3500']);
    $depuisLApi = ligneDuJeu(['chiffre_d_affaires' => 1_000, 'ebe' => null, 'resultat_net' => 12.5]);

    expect($depuisLeCsv->chiffreAffaires)->toBe(74_731_000_000)
        ->and($depuisLeCsv->ebe)->toBeNull()
        ->and($depuisLeCsv->resultatNet)->toBe(-3_500)
        ->and($depuisLApi->chiffreAffaires)->toBe(1_000)
        ->and($depuisLApi->ebe)->toBeNull()
        ->and($depuisLApi->resultatNet)->toBeNull();
});

test('une ligne sans SIREN de neuf chiffres ou sans date de clôture lisible n\'est lue sous aucun exercice', function (array $remplace): void {
    expect(LigneRatios::depuis($remplace + [
        'siren' => SIREN_EXERCICE,
        'date_cloture_exercice' => '2023-12-31',
    ]))->toBeNull();
})->with([
    'SIREN trop court' => [['siren' => '55210055']],
    'SIREN absent' => [['siren' => null]],
    'date absente' => [['date_cloture_exercice' => '']],
    'date impossible' => [['date_cloture_exercice' => '2023-02-30']],
    'date en français' => [['date_cloture_exercice' => '31/12/2023']],
]);

test('l\'extrait du fichier se lit ligne à ligne, séparateur point-virgule', function (): void {
    $lignes = array_map(LigneRatios::depuis(...), iterator_to_array(FichierDuJeu::lignes(base_path('tests/Support/ratios-inpi-bce-extrait.csv'), LigneRatios::CHAMPS), false));

    expect($lignes)->toHaveCount(3)
        ->and($lignes[0]->chiffreAffaires)->toBe(1_200_000)
        ->and($lignes[1]->chiffreAffaires)->toBeNull()
        ->and($lignes[1]->resultatNet)->toBe(45_000)
        ->and($lignes[2]->consolide)->toBeTrue();
});

test('un fichier sans l\'un des champs attendus, ou absent, est refusé', function (): void {
    $chemin = tempnam(sys_get_temp_dir(), 'ratios');
    file_put_contents($chemin, "siren;date_cloture_exercice\n552100554;2023-12-31\n");

    try {
        expect(fn () => iterator_to_array(FichierDuJeu::lignes($chemin, LigneRatios::CHAMPS)))
            ->toThrow(RuntimeException::class, 'Champs absents de '.basename($chemin).' : chiffre_d_affaires, ebe, resultat_net, confidentiality, type_bilan');
    } finally {
        unlink($chemin);
    }

    expect(fn () => iterator_to_array(FichierDuJeu::lignes($chemin, LigneRatios::CHAMPS)))->toThrow(RuntimeException::class, 'illisible');
});
