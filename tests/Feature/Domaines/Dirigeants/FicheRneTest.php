<?php

use App\Domaines\Dirigeants\Regles\FicheMalFormee;
use App\Domaines\Dirigeants\Regles\FicheRne;
use App\Domaines\Dirigeants\Regles\PersonneCle;
use Tests\Support\RnePayload;

/**
 * Lecture d'une fiche du RNE (ADR-015) : forme de l'API v4, la même que celle du stock.
 */
test('un pouvoir d\'une personne physique devient un mandat, fonction lue dans la table', function (): void {
    $fiche = FicheRne::depuis(RnePayload::fiche([
        RnePayload::pouvoir('Dupont', ['Jean', 'Paul'], '73', '1965-04', ['dateEffet' => '2018-03-12']),
    ]));

    expect($fiche->mandats)->toHaveCount(1);

    $mandat = $fiche->mandats[0];

    expect($mandat->nom)->toBe('Jean Paul Dupont')
        ->and($mandat->type)->toBe('pp')
        ->and($mandat->codeRole)->toBe('73')
        ->and($mandat->role)->toBe('Président de SAS')
        ->and($mandat->typeRole)->toBe('executive')
        ->and($mandat->dateEffet)->toBe('2018-03-12')
        ->and($mandat->naissance)->toBe('1965-04-01')
        ->and($mandat->personneCle)->toBe('DUPONT|JEAN PAUL|1965-04');
});

test('la date d\'effet est dateEffet, sinon dateDebut', function (): void {
    $fiche = FicheRne::depuis(RnePayload::fiche([
        RnePayload::pouvoir('A', ['X'], '30', '1965-04', ['dateEffet' => '2019-01-02', 'dateDebut' => '2010-01-01']),
        RnePayload::pouvoir('B', ['X'], '30', '1965-04', ['dateDebut' => '2010-05-06T00:00:00']),
        RnePayload::pouvoir('C', ['X'], '30', '1965-04'),
        RnePayload::pouvoir('D', ['X'], '30', '1965-04', ['dateEffet' => '2019-13-45']),
    ]));

    expect(array_map(fn ($mandat): ?string => $mandat->dateEffet, $fiche->mandats))
        ->toBe(['2019-01-02', '2010-05-06', null, null]);
});

test('une date de naissance illisible est vide, et absente de la clé de la personne', function (?string $naissance): void {
    $fiche = FicheRne::depuis(RnePayload::fiche([RnePayload::pouvoir('Dupont', ['Jean'], '30', $naissance)]));

    expect($fiche->mandats[0]->naissance)->toBeNull()
        ->and($fiche->mandats[0]->personneCle)->toBe('DUPONT|JEAN|');
})->with([
    'mois impossible' => ['1965-13'],
    'illisible' => ['inconnue'],
    'absente' => [null],
]);

test('une date de naissance implausible est vide, mais son mois reste dans la clé : elle ne change pas quand l\'âge passe une borne', function (string $naissance): void {
    $fiche = FicheRne::depuis(RnePayload::fiche([RnePayload::pouvoir('Dupont', ['Jean'], '30', $naissance)]));

    expect($fiche->mandats[0]->naissance)->toBeNull()
        ->and($fiche->mandats[0]->personneCle)->toBe('DUPONT|JEAN|'.$naissance);
})->with([
    'trop jeune' => [date('Y').'-01'],
    'trop vieux' => ['1850-01'],
]);

test('un code absent de la table reste en code, une fonction sans code n\'en a pas', function (): void {
    $fiche = FicheRne::depuis(RnePayload::fiche([
        RnePayload::pouvoir('Dupont', ['Jean'], '999'),
        RnePayload::pouvoir('Martin', ['Luc'], ''),
    ]));

    expect($fiche->mandats[0]->codeRole)->toBe('999')
        ->and($fiche->mandats[0]->role)->toBe('Fonction non reconnue')
        ->and($fiche->mandats[0]->typeRole)->toBe('board')
        ->and($fiche->mandats[1]->codeRole)->toBeNull()
        ->and($fiche->mandats[1]->role)->toBe('Fonction non reconnue');
});

test('une personne morale dirigeante est un mandat pm, sans date de naissance', function (): void {
    $fiche = FicheRne::depuis(RnePayload::fiche([RnePayload::pouvoirSociete('HOLDING DUPONT', '65', ['dateEffet' => '2020-02-03'])]));

    $mandat = $fiche->mandats[0];

    expect($mandat->type)->toBe('pm')
        ->and($mandat->nom)->toBe('HOLDING DUPONT')
        ->and($mandat->naissance)->toBeNull()
        ->and($mandat->role)->toBe('Administrateur')
        ->and($mandat->dateEffet)->toBe('2020-02-03');
});

test('un entrepreneur individuel prend le code 101, son libellé et son type de la table', function (): void {
    $fiche = FicheRne::depuis(RnePayload::entrepreneur('Martin', ['Luc'], '1960-11'));

    expect($fiche->mandats)->toHaveCount(1)
        ->and($fiche->mandats[0]->codeRole)->toBe('101')
        ->and($fiche->mandats[0]->role)->toBe('Entrepreneur')
        ->and($fiche->mandats[0]->typeRole)->toBe('executive')
        ->and($fiche->mandats[0]->type)->toBe('pp')
        ->and($fiche->mandats[0]->naissance)->toBe('1960-11-01')
        ->and($fiche->capital)->toBeNull();
});

test('un pouvoir sans nom ni dénomination est ignoré et compté', function (): void {
    $fiche = FicheRne::depuis(RnePayload::fiche([
        RnePayload::pouvoir('', [], '30'),
        ['roleEntreprise' => '30'],
        RnePayload::pouvoir('Dupont', ['Jean'], '30'),
    ]));

    expect($fiche->mandats)->toHaveCount(1)
        ->and($fiche->pouvoirsIgnores)->toBe(2);
});

test('le capital et sa devise viennent de la description, un capital à 0 s\'écrit vide', function (): void {
    $avecCapital = FicheRne::depuis(RnePayload::fiche([], ['montantCapital' => 7500.0, 'deviseCapital' => 'EUR']));
    $sansCapital = FicheRne::depuis(RnePayload::fiche([], ['montantCapital' => 0, 'deviseCapital' => 'EUR']));
    $absent = FicheRne::depuis(RnePayload::fiche([], ['montantCapital' => null, 'deviseCapital' => null]));

    expect($avecCapital->capital)->toBe(7500)
        ->and($avecCapital->devise)->toBe('EUR')
        ->and($sansCapital->capital)->toBeNull()
        ->and($sansCapital->devise)->toBeNull()
        ->and($absent->capital)->toBeNull();
});

test('la devise est un code à trois lettres : le franc écrit en toutes lettres devient FRF, un autre texte s\'écrit vide', function (string $lue, ?string $attendue): void {
    $fiche = FicheRne::depuis(RnePayload::fiche([], ['montantCapital' => 50000, 'deviseCapital' => $lue]));

    expect($fiche->capital)->toBe(50000)
        ->and($fiche->devise)->toBe($attendue);
})->with([
    'code' => ['USD', 'USD'],
    'Franc Français' => ['Franc Français', 'FRF'],
    'Francs' => ['Francs', 'FRF'],
    'Francs Français' => ['Francs Français', 'FRF'],
    'texte inconnu trop long' => ['Livre sterling britannique', null],
    'vide' => ['', null],
]);

test('l\'opposition à la prospection est vraie quand diffusionCommerciale vaut false', function (): void {
    $opposee = FicheRne::depuis(RnePayload::fiche(formality: ['diffusionCommerciale' => false]));
    $diffusee = FicheRne::depuis(RnePayload::fiche());
    $silencieuse = FicheRne::depuis(['formality' => ['content' => ['personneMorale' => []]]]);

    expect($opposee->opposition)->toBeTrue()
        ->and($diffusee->opposition)->toBeFalse()
        ->and($silencieuse->opposition)->toBeFalse()
        ->and($opposee->oppositionLue)->toBeTrue()
        ->and($diffusee->oppositionLue)->toBeTrue()
        ->and($silencieuse->oppositionLue)->toBeFalse();
});

test('une fiche sans formality.content est mal formée', function (array $fiche): void {
    FicheRne::depuis($fiche);
})->with([
    'vide' => [[]],
    'sans contenu' => [['formality' => ['siren' => '552100554']]],
    'contenu vide' => [['formality' => ['content' => []]]],
    'contenu à la racine, forme de l\'ancienne API v3' => [['content' => ['personneMorale' => []]]],
])->throws(FicheMalFormee::class);

test('la clé d\'une personne est normalisée : majuscules, sans accents ni espaces doubles', function (): void {
    expect(PersonneCle::depuis('Hélène  Dupont', ['Anne-Sophie', 'Émilie'], '1970-02-01'))->toBe('HELENE DUPONT|ANNE-SOPHIE EMILIE|1970-02')
        ->and(PersonneCle::depuis('DUPONT', ['anne-sophie  emilie'], '1970-02-01'))->toBe('DUPONT|ANNE-SOPHIE EMILIE|1970-02')
        ->and(PersonneCle::depuis('Dupont', [], null))->toBe('DUPONT||');
});
