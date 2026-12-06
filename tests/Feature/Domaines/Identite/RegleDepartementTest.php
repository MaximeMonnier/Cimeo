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

test('un filtre reçu ne garde que les clés des cartes', function (array $demandes, array $attendu): void {
    expect(Departement::filtrerDemandes($demandes))->toBe($attendu);
})->with([
    'joker %' => [['%'], []],
    'joker _' => [['_'], []],
    'Paris' => [['75'], ['75']],
    'Guadeloupe' => [['971'], ['971']],
    'Corse stockée 20' => [['20', '2A'], ['20']],
    '97 vaut les départements et collectivités 97x' => [['97'], ['971', '972', '973', '974', '975', '976', '977', '978']],
    '98 vaut les collectivités 98x' => [['98'], ['984', '986', '987', '988']],
    'espaces et doublons' => [[' 13 ', '13'], ['13']],
    'valeur qui n\'est pas un texte' => [[['75'], null, 75], ['75']],
    'rien' => [[], []],
]);

test('un département écrit dans une annonce se lit sous les clés des cartes', function (?string $texte, ?string $attendu): void {
    expect(Departement::duTexte($texte))->toBe($attendu);
})->with([
    'code' => ['75', '75'],
    'code entre parenthèses' => ['(75)', '75'],
    'code entouré d\'espaces' => [' ( 59 ) ', '59'],
    'Corse-du-Sud en code' => ['2A', '20'],
    'Haute-Corse en code, minuscule' => ['2b', '20'],
    'code corse stocké' => ['20', '20'],
    'Guadeloupe en code' => ['971', '971'],
    'Nouvelle-Calédonie en code' => ['(988)', '988'],
    'nom' => ['Nord', '59'],
    'nom à tirets' => ['Alpes-de-Haute-Provence', '04'],
    'nom sans accent ni casse' => ['cote d\'or', '21'],
    'nom accentué en majuscules' => ['CÔTES-D\'ARMOR', '22'],
    'apostrophe courbe' => ['Val-d’Oise', '95'],
    'nom d\'adresse web, apostrophe retirée' => ['val-doise', '95'],
    'apostrophe écrite en espace' => ['Val d Oise', '95'],
    'nom d\'adresse web, Côte-d\'Or' => ['cote-dor', '21'],
    'nom d\'adresse web, Réunion' => ['la-reunion', '974'],
    'Corse-du-Sud' => ['Corse-du-Sud', '20'],
    'Haute-Corse' => ['Haute-Corse', '20'],
    'Corse' => ['Corse', '20'],
    'Réunion' => ['La Réunion', '974'],
    'code hors des cartes' => ['96', null],
    'préfixe d\'outre-mer seul' => ['97', null],
    'code à quatre chiffres' => ['7500', null],
    'lettre inconnue' => ['2C', null],
    'nom inconnu' => ['Atlantide', null],
    'phrase' => ['Paris 75', null],
    'vide' => ['', null],
    'espaces' => ['  ', null],
    'rien' => [null, null],
]);

test('les noms des départements sont ceux des cartes', function (): void {
    $source = (string) file_get_contents(dirname(__DIR__, 4).'/resources/js/lib/departmentCoordinates.ts');
    preg_match_all("/^\s+'(\d{2,3})':\s*\{.*?name:\s*(?:'([^']*)'|\"([^\"]*)\")/ms", $source, $cartes, PREG_SET_ORDER);

    $attendu = [];

    foreach ($cartes as $carte) {
        $attendu[$carte[2] !== '' ? $carte[2] : $carte[3]] = $carte[1];
    }

    // Les cartes agrègent la Corse sous `20` : les deux départements corses s'ajoutent.
    $attendu += ['Corse-du-Sud' => '20', 'Haute-Corse' => '20'];

    expect($attendu)->toHaveCount(count(Departement::CODES) + 2)
        ->and(Departement::NOMS)->toEqual($attendu)
        ->and(array_values(array_unique(Departement::NOMS)))->toEqualCanonicalizing(Departement::CODES);
});
