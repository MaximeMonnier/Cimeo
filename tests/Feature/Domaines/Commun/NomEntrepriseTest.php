<?php

use App\Domaines\Commun\Regles\NomEntreprise;

/**
 * @param  array<string, list<string|null>>  $noms  noms par SIREN
 * @return list<array{siren: string, noms: list<string|null>}>
 */
function candidatsParNom(array $noms): array
{
    return array_map(
        fn (string|int $siren, array $liste): array => ['siren' => (string) $siren, 'noms' => $liste],
        array_keys($noms),
        $noms,
    );
}

test('le nom se compare sans accent, casse, ponctuation ni forme juridique', function (string $texte, string $attendu): void {
    expect(NomEntreprise::nom($texte))->toBe($attendu);
})->with([
    'forme juridique et trait d\'union' => ['SARL Olf-Marcq', 'OLF MARCQ'],
    'accents et casse' => ['pâtisserie-élysée', 'PATISSERIE ELYSEE'],
    'mots de raison sociale' => ['Ets Martin et Fils', 'MARTIN ET FILS'],
    'réduit à sa forme' => ['SARL', ''],
]);

test('le nom de rien est vide', function (): void {
    expect(NomEntreprise::nom(null))->toBe('');
});

test('un seul candidat dont un nom égale le texte donne son SIREN', function (): void {
    $candidats = candidatsParNom([
        '123456789' => ['OLF MARCQ', null, null],
        '987654321' => ['FLEURS DU NORD', null, null],
    ]);

    expect(NomEntreprise::sirenUnique('SARL Olf Marcq', $candidats))->toBe('123456789')
        ->and(NomEntreprise::sirens('SARL Olf Marcq', $candidats))->toBe(['123456789']);
});

test('le sigle ou l\'enseigne rattachent aussi, accents et ponctuation ignorés', function (string $titre): void {
    $candidats = candidatsParNom([
        '123456789' => ['SOCIETE DES BOULANGERIES REUNIES', 'SBR', 'Pâtisserie Élysée'],
    ]);

    expect(NomEntreprise::sirenUnique($titre, $candidats))->toBe('123456789');
})->with(['SBR', 'PATISSERIE ÉLYSÉE', 'pâtisserie-élysée']);

test('deux candidats : aucun rattachement', function (): void {
    $candidats = candidatsParNom([
        '123456789' => ['BOULANGERIE', null, null],
        '987654321' => ['MARTIN', null, 'Boulangerie'],
    ]);

    expect(NomEntreprise::sirenUnique('Boulangerie', $candidats))->toBeNull()
        ->and(NomEntreprise::sirens('Boulangerie', $candidats))->toBe(['123456789', '987654321']);
});

test('deux noms d\'une même entreprise ne font qu\'un candidat', function (): void {
    expect(NomEntreprise::sirenUnique('ACAMAS', candidatsParNom([
        '123456789' => ['ACAMAS', 'ACAMAS', 'ACAMAS'],
    ])))->toBe('123456789');
});

test('aucun nom égal : aucun candidat', function (): void {
    expect(NomEntreprise::sirenUnique('Groupe industriel de moules', candidatsParNom([
        '123456789' => ['MOULES INDUSTRIE', null, null],
    ])))->toBeNull();
});

test('un titre réduit à sa forme juridique ne rattache rien', function (): void {
    expect(NomEntreprise::sirenUnique('Sarl.', candidatsParNom(['123456789' => ['SARL', null, null]])))->toBeNull()
        ->and(NomEntreprise::sirens('Sarl.', candidatsParNom(['123456789' => ['SARL', null, null]])))->toBe([]);
});

test('les candidats se lisent en flux, un SIREN tout en chiffres reste un texte', function (): void {
    $candidats = (function (): Generator {
        yield ['siren' => '123456789', 'noms' => ['ACAMAS']];
        yield ['siren' => '123456789', 'noms' => ['ACAMAS INTERNATIONAL']];
    })();

    expect(NomEntreprise::sirens('Acamas', $candidats))->toBe(['123456789']);
});
