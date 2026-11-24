<?php

use App\Domaines\Commun\AppelsExternes\Ban\Geocoder;
use App\Domaines\Commun\CodesGeographiques;
use App\Domaines\Identite\Regles\Departement;

test('le département se lit au code commune, sinon au code postal', function (?string $codeCommune, ?string $codePostal, ?string $attendu): void {
    expect(Departement::de($codeCommune, $codePostal))->toBe($attendu);
})->with([
    'Corse-du-Sud' => ['2A004', '20000', '20'],
    'Haute-Corse' => ['2B033', '20200', '20'],
    'Guadeloupe' => ['97105', '97100', '971'],
    'Saint-Barthélemy' => ['97701', '97133', '977'],
    'Nouvelle-Calédonie' => ['98818', '98800', '988'],
    'lettre inconnue en tête du code commune' => ['2C004', '20000', null],
    'Paris' => ['75056', '75001', '75'],
    'code commune avant code postal' => ['13202', '75001', '13'],
    'code commune vide, code postal corse' => ['', '20090', '20'],
    'code commune non diffusé, code postal' => ['[ND]', '69001', '69'],
    'code postal non diffusé' => [null, '[ND]', null],
    'Monaco' => [null, '98000', null],
    'commune étrangère' => ['99138', null, null],
    'rien' => [null, null, null],
]);

test('un code commune a la même forme valable pour la BAN et pour le département', function (string $code, bool $valable): void {
    expect(CodesGeographiques::codeCommune($code) !== null)->toBe($valable)
        ->and(Geocoder::accepte('1 rue de la paix', $code, null))->toBe($valable)
        ->and(Departement::de($code, null) !== null)->toBe($valable);
})->with([
    'Corse-du-Sud' => ['2A004', true],
    'Corse en minuscules' => ['2a004', true],
    'blancs autour' => [' 2b033 ', true],
    'Paris' => ['75056', true],
    'quatre chiffres' => ['7505', false],
    'outre-mer' => ['97133', true],
    'lettres' => ['ABCDE', false],
]);

test('un code postal a la même forme valable pour la BAN et pour le département', function (string $code, bool $valable): void {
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

test('les codes du département sont les clés des cartes', function (): void {
    $source = (string) file_get_contents(dirname(__DIR__, 4).'/resources/js/lib/departmentCoordinates.ts');
    preg_match_all("/^\s+'(\d{2,3})':/m", $source, $cles);

    expect($cles[1])->toBe(Departement::CODES);
});
