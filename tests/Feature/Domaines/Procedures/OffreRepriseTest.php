<?php

use App\Domaines\Procedures\Regles\OffreReprise;

function ficheActify(string $nom): string
{
    return (string) file_get_contents(base_path("tests/Support/actify/{$nom}.html"));
}

test('une fiche en commercialisation se lit entière, rue et contacts écartés', function (): void {
    $offre = OffreReprise::lire('https://actify.fr/entreprises-liquidation-judiciaire/boulangerie-4/', ficheActify('fiche-en-commercialisation'));

    expect($offre->adresse)->toBe('https://actify.fr/entreprises-liquidation-judiciaire/boulangerie-4/')
        ->and($offre->titre)->toBe('BOULANGERIE')
        ->and($offre->reference)->toBe('4990893_3')
        ->and($offre->statut)->toBe('En commercialisation')
        ->and($offre->publieeLe?->toDateString())->toBe('2026-11-18')
        ->and($offre->offresAvantLe?->toDateString())->toBe('2027-01-04')
        ->and($offre->chiffreAffaires)->toBeNull()
        ->and($offre->effectif)->toBeNull()
        ->and($offre->codePostal)->toBe('94120')
        ->and($offre->commune)->toBe('FONTENAY-SOUS-BOIS');
});

test('une fiche en négociation garde son statut et sa date limite passée', function (): void {
    $offre = OffreReprise::lire('https://actify.fr/entreprises-liquidation-judiciaire/olf-marcq/', ficheActify('fiche-en-negociation'));

    expect($offre->titre)->toBe('OLF MARCQ')
        ->and($offre->reference)->toBe('4372_1')
        ->and($offre->statut)->toBe('En negociation')
        ->and($offre->publieeLe?->toDateString())->toBe('2026-10-22')
        ->and($offre->offresAvantLe?->toDateString())->toBe('2026-11-20')
        ->and($offre->codePostal)->toBe('59700')
        ->and($offre->commune)->toBe('MARCQ-EN-BAROEUL');
});

test('une tranche renseignée est gardée telle qu\'écrite', function (): void {
    $offre = OffreReprise::lire('https://actify.fr/entreprises-liquidation-judiciaire/acamas-international/', ficheActify('fiche-avec-effectif'));

    expect($offre->titre)->toBe('ACAMAS (INTERNATIONAL)')
        ->and($offre->effectif)->toBe('Entre 0 et 5')
        ->and($offre->chiffreAffaires)->toBeNull()
        ->and($offre->codePostal)->toBe('75008')
        ->and($offre->commune)->toBe('PARIS-8E-ARRONDISSEMENT');
});

test('aucun champ ne garde le contact de l\'étude', function (string $nom): void {
    $offre = OffreReprise::lire('https://actify.fr/x/', ficheActify($nom));
    $valeurs = implode(' | ', array_map(strval(...), array_filter(get_object_vars($offre), fn (mixed $valeur): bool => $valeur !== null)));

    expect($valeurs)->not->toContain('FICTIVE')
        ->and($valeurs)->not->toContain('Exemple')
        ->and($valeurs)->not->toContain('@')
        ->and($valeurs)->not->toContain('00 00');
})->with(['fiche-en-commercialisation', 'fiche-en-negociation', 'fiche-avec-effectif']);

test('une date absente ou impossible est vide, pas inventée', function (): void {
    $html = '<div class="header-single-annonce"><span>Date de publication : 31/02/2026</span><h1>SARL TEST</h1></div>';

    $offre = OffreReprise::lire('https://actify.fr/x/', $html);

    expect($offre->publieeLe)->toBeNull()
        ->and($offre->offresAvantLe)->toBeNull()
        ->and($offre->reference)->toBeNull()
        ->and($offre->codePostal)->toBeNull()
        ->and($offre->commune)->toBeNull();
});

test('une page sans titre n\'est pas une fiche lisible', function (): void {
    expect(fn () => OffreReprise::lire('https://actify.fr/x/', '<html><body><p>Maintenance</p></body></html>'))
        ->toThrow(UnexpectedValueException::class, 'https://actify.fr/x/');
});
