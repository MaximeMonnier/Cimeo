<?php

use App\Domaines\Procedures\Regles\Effet;
use App\Domaines\Procedures\Regles\Etat;
use App\Domaines\Procedures\Regles\NatureJugement;
use Tests\Support\NaturesJugement;

test('une nature donne son effet', function (string $nature, string $sorte, ?string $type): void {
    expect(NatureJugement::effet($nature, 'Ouvre la procédure de redressement'))->toEqual(new Effet($sorte, $type));
})->with(NaturesJugement::AVEC_EFFET);

test('une nature générique se lit au début du complément', function (string $nature, string $complement, string $sorte, ?string $type): void {
    expect(NatureJugement::effet($nature, $complement))->toEqual(new Effet($sorte, $type));
})->with(NaturesJugement::GENERIQUES);

test('un complément manquant laisse une nature générique sans effet', function (): void {
    expect(NatureJugement::effet('Autre jugement et ordonnance', null))->toEqual(new Effet(Effet::SANS_EFFET));
});

test('la comparaison ignore la casse et confond les apostrophes', function (): void {
    expect(NatureJugement::effet('JUGEMENT D’OUVERTURE DE LIQUIDATION JUDICIAIRE', null))
        ->toEqual(new Effet(Effet::OUVERTURE, Etat::LIQUIDATION));
});

test('toute autre nature est sans effet', function (?string $nature): void {
    expect(NatureJugement::effet($nature, 'Ouvre la procédure de redressement'))->toEqual(new Effet(Effet::SANS_EFFET));
})->with(NaturesJugement::SANS_EFFET);

test('seul un type d\'effet donne une catégorie particulière', function (?string $type, string $categorie): void {
    expect((new Effet(Effet::OUVERTURE, $type))->categorie())->toBe($categorie);
})->with([
    [Etat::LIQUIDATION, 'liquidation'],
    [Etat::REDRESSEMENT, 'judicial_recovery'],
    [Etat::SAUVEGARDE, 'safeguard'],
    [null, 'other'],
]);
