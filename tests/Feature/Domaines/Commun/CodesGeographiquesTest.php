<?php

use App\Domaines\Commun\AppelsExternes\Ban\Geocoder;
use App\Domaines\Commun\Regles\CodesGeographiques;
use App\Domaines\Identite\Regles\Departement;

// Les cas valables sont pris dans des départements de `Departement::CODES` : la règle du
// département écarte aussi un code de bonne forme hors de cette liste (commune étrangère `99…`).

test('la BAN et le département acceptent les mêmes codes commune, pris dans des départements connus', function (string $code, bool $valable): void {
    expect(CodesGeographiques::codeCommune($code) !== null)->toBe($valable)
        ->and(Geocoder::accepte('1 rue de la paix', $code, null))->toBe($valable)
        ->and(Departement::de($code, null) !== null)->toBe($valable);
})->with([
    'Corse-du-Sud' => ['2A004', true],
    'Corse en minuscules' => ['2a004', true],
    'blancs autour' => [' 2b033 ', true],
    'Paris' => ['75056', true],
    'quatre chiffres' => ['7505', false],
    'Guadeloupe' => ['97105', true],
    'lettres' => ['ABCDE', false],
]);

test('la BAN et le département acceptent les mêmes codes postaux, pris dans des départements connus', function (string $code, bool $valable): void {
    expect(CodesGeographiques::codePostal($code) !== null)->toBe($valable)
        ->and(Geocoder::accepte('1 rue de la paix', null, $code))->toBe($valable)
        ->and(Departement::de(null, $code) !== null)->toBe($valable);
})->with([
    'Paris' => ['75001', true],
    'blancs autour' => [' 75001 ', true],
    'quatre chiffres' => ['7500', false],
    'code commune corse' => ['2A004', false],
    'outre-mer' => ['97133', true],
    'lettres' => ['ABCDE', false],
]);

test('un code commune mal formé fait lire le code postal, pour la BAN comme pour le département', function (string $codeCommune, ?string $codePostal, bool $valable): void {
    expect(Geocoder::accepte('1 rue de la paix', $codeCommune, $codePostal))->toBe($valable)
        ->and(Departement::de($codeCommune, $codePostal) !== null)->toBe($valable);
})->with([
    'lettre inconnue, code postal corse' => ['2C004', '20000', true],
    'quatre chiffres, code postal' => ['7505', '69001', true],
    'mal formé, code postal mal formé' => ['2C004', '7500', false],
    'mal formé, sans code postal' => ['2C004', null, false],
]);
