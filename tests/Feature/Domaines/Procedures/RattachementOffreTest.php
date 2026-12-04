<?php

use App\Domaines\Procedures\Regles\RattachementOffre;

/**
 * @param  array<string, list<string|null>>  $noms  noms par SIREN
 * @return Closure(): list<array{siren: string, noms: list<string|null>}>
 */
function candidatsOffre(array $noms): Closure
{
    return fn (): array => array_map(
        fn (string|int $siren, array $liste): array => ['siren' => (string) $siren, 'noms' => $liste],
        array_keys($noms),
        $noms,
    );
}

function sansCandidat(): Closure
{
    return fn (): array => [];
}

test('un seul nom égal au stock rattache par le stock, sans lire les cibles', function (): void {
    $cibles = fn (): array => throw new LogicException('les cibles ne se lisent pas');

    $rattachement = RattachementOffre::rattacher('SARL Olf Marcq', candidatsOffre([
        '123456789' => ['OLF MARCQ', null, null],
        '987654321' => ['FLEURS DU NORD', null, null],
    ]), $cibles);

    expect($rattachement)->toBe(['siren' => '123456789', 'methode' => RattachementOffre::PAR_STOCK]);
});

test('deux candidats au stock : aucun rattachement, sans se rabattre sur les cibles', function (): void {
    $rattachement = RattachementOffre::rattacher('Boulangerie', candidatsOffre([
        '123456789' => ['BOULANGERIE', null, null],
        '987654321' => ['MARTIN', null, 'Boulangerie'],
    ]), candidatsOffre(['111111111' => ['BOULANGERIE']]));

    expect($rattachement)->toBeNull();
});

test('sans candidat au stock, une seule cible du département rattache par les cibles', function (): void {
    $rattachement = RattachementOffre::rattacher('ACAMAS (INTERNATIONAL)', sansCandidat(), candidatsOffre([
        '555555555' => ['Acamas International SAS'],
        '666666666' => ['AUTRE'],
    ]));

    expect($rattachement)->toBe(['siren' => '555555555', 'methode' => RattachementOffre::PAR_CIBLE]);
});

test('deux cibles au même nom : aucun rattachement', function (): void {
    expect(RattachementOffre::rattacher('ACAMAS', sansCandidat(), candidatsOffre([
        '555555555' => ['ACAMAS'],
        '666666666' => ['SARL ACAMAS'],
    ])))->toBeNull();
});

test('aucun nom égal nulle part : aucun rattachement', function (): void {
    expect(RattachementOffre::rattacher('Groupe industriel de moules', candidatsOffre([
        '123456789' => ['MOULES INDUSTRIE', null, null],
    ]), candidatsOffre(['555555555' => ['GROUPE INDUSTRIEL']])))->toBeNull();
});

test('un titre réduit à sa forme juridique ne lit ni le stock ni les cibles', function (): void {
    $illisible = fn (): array => throw new LogicException('aucune liste ne se lit');

    expect(RattachementOffre::rattacher('Sarl.', $illisible, $illisible))->toBeNull()
        ->and(RattachementOffre::rattacher('SARL', $illisible, $illisible))->toBeNull();
});
