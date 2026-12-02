<?php

use App\Domaines\Commun\Regles\Empreinte;

test('l\'empreinte des entrées du géocodage est celle d\'avant la brique', function (): void {
    expect(Empreinte::de(['1 RUE', '75002', '75102']))->toBe(md5('1 RUE|75002|75102'));
});

test('une valeur nulle vaut la chaîne vide', function (): void {
    expect(Empreinte::de(['1 RUE', null, null]))->toBe(md5('1 RUE||'))
        ->and(Empreinte::de([null, '75002', null]))->toBe(md5('|75002|'));
});

test('un nombre et un booléen s\'écrivent comme leur texte, le booléen en 1 ou 0', function (): void {
    expect(Empreinte::de([12, 1.5, true, false]))->toBe(md5('12|1.5|1|0'));
});

test('l\'ordre des entrées compte, et une entrée changée change l\'empreinte', function (): void {
    expect(Empreinte::de(['a', 'b']))->not->toBe(Empreinte::de(['b', 'a']))
        ->and(Empreinte::de(['a', 'b']))->not->toBe(Empreinte::de(['a', 'c']))
        ->and(Empreinte::de(['a', 'b']))->toBe(Empreinte::de(['a', 'b']));
});
