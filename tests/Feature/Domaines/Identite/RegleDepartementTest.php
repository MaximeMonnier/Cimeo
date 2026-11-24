<?php

use App\Domaines\Identite\Regles\Departement;

test('le département se lit au code commune, sinon au code postal', function (?string $codeCommune, ?string $codePostal, ?string $attendu): void {
    expect(Departement::de($codeCommune, $codePostal))->toBe($attendu);
})->with([
    'Corse-du-Sud' => ['2A004', '20000', '20'],
    'Haute-Corse' => ['2B033', '20200', '20'],
    'Guadeloupe' => ['97105', '97100', '971'],
    'Saint-Barthélemy' => ['97701', '97133', '977'],
    'Nouvelle-Calédonie' => ['98818', '98800', '988'],
    'lettre inconnue en tête du code commune, code postal' => ['2C004', '20000', '20'],
    'code commune mal formé, code postal' => ['7505', '69001', '69'],
    'code commune mal formé, sans code postal' => ['2C004', null, null],
    'Paris' => ['75056', '75001', '75'],
    'code commune avant code postal' => ['13202', '75001', '13'],
    'code commune vide, code postal corse' => ['', '20090', '20'],
    'code commune non diffusé, code postal' => ['[ND]', '69001', '69'],
    'code postal non diffusé' => [null, '[ND]', null],
    'Monaco' => [null, '98000', null],
    'commune étrangère' => ['99138', null, null],
    'rien' => [null, null, null],
]);

test('les codes du département sont les clés des cartes', function (): void {
    $source = (string) file_get_contents(dirname(__DIR__, 4).'/resources/js/lib/departmentCoordinates.ts');
    preg_match_all("/^\s+'(\d{2,3})':/m", $source, $cles);

    expect($cles[1])->toBe(Departement::CODES);
});
