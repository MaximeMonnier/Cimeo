<?php

use App\Domaines\Scores\Regles\Vente;
use Illuminate\Support\Facades\Date;

/**
 * Ce qui prouve qu'une entreprise a vendu (`METIER.md`, § Entreprise qui a vendu ; ADR-016).
 */
function annonceDeFonds(mixed $liste): array
{
    return ['fields' => ['listeprecedentproprietaire' => $liste]];
}

function cedantEnTexte(string $numero): string
{
    return (string) json_encode(['personne' => ['typePersonne' => 'pm', 'numeroImmatriculation' => ['numeroIdentification' => $numero]]]);
}

test('le cédant est le précédent propriétaire de l\'annonce, espaces retirés', function (): void {
    expect(Vente::cedantDuFonds(annonceDeFonds(cedantEnTexte('853 096 303')), 'annonce', 'Vente', '442896270'))->toBe('853096303');
});

test('le cédant se lit aussi dans une liste de personnes, ou une liste déjà décodée', function (): void {
    $liste = ['personne' => [['numeroImmatriculation' => ['numeroIdentification' => '853096303']], ['numeroImmatriculation' => ['numeroIdentification' => '111111111']]]];

    expect(Vente::cedantDuFonds(annonceDeFonds(json_encode($liste)), null, null, '442896270'))->toBe('853096303')
        ->and(Vente::cedantDuFonds(annonceDeFonds($liste), null, null, '442896270'))->toBe('853096303');
});

test('une annonce sans cédant lisible ne donne aucune vente', function (mixed $liste): void {
    expect(Vente::cedantDuFonds(annonceDeFonds($liste), 'annonce', 'Vente', '442896270'))->toBeNull();
})->with([
    'liste absente' => [null],
    'texte qui n\'est pas du JSON' => ['pas du json'],
    'numéro trop court' => [fn () => cedantEnTexte('12345')],
    'sans numéro' => [json_encode(['personne' => ['denomination' => 'X']])],
]);

test('un rectificatif, une annulation, un apport et une attribution ne sont pas une vente', function (?string $sousType, ?string $categorie): void {
    expect(Vente::cedantDuFonds(annonceDeFonds(cedantEnTexte('853096303')), $sousType, $categorie, '442896270'))->toBeNull();
})->with([
    'rectificatif' => ['rectificatif', 'Vente'],
    'annulation' => ['Annulation', null],
    'apport' => ['annonce', 'Apport en société'],
    'attribution' => ['annonce', 'Attribution par partage'],
]);

test('un cédant qui est aussi l\'acquéreur ne vend rien', function (): void {
    expect(Vente::cedantDuFonds(annonceDeFonds(cedantEnTexte('853096303')), 'annonce', 'Vente', '853096303'))->toBeNull();
});

test('une vente de fonds ne compte que si une radiation du cédant suit, le jour même ou après', function (): void {
    $publication = Date::parse('2025-03-10');

    expect(Vente::radiationSuit($publication, []))->toBeFalse()
        ->and(Vente::radiationSuit($publication, [Date::parse('2025-03-09')]))->toBeFalse()
        ->and(Vente::radiationSuit($publication, [Date::parse('2025-03-10')]))->toBeTrue()
        ->and(Vente::radiationSuit($publication, [Date::parse('2024-01-01'), Date::parse('2025-06-01')]))->toBeTrue();
});

test('un jugement qui arrête un plan de cession est reconnu, pas un autre jugement', function (?string $nature, bool $attendu): void {
    expect(Vente::planDeCessionArrete($nature))->toBe($attendu);
})->with([
    ['Jugement arrêtant un plan de cession', true],
    ['jugement arretant un plan de cession', true],
    ['Jugement modifiant le plan de cession', false],
    ['Jugement prononçant la résolution du plan de cession', false],
    ['Jugement arrêtant le plan de sauvegarde', false],
    [null, false],
]);

test('la résolution du plan, publiée le jour du jugement ou après, annule la vente judiciaire', function (): void {
    $jugement = Date::parse('2025-03-10');

    expect(Vente::planAnnule($jugement, []))->toBeFalse()
        ->and(Vente::planAnnule($jugement, [Date::parse('2025-03-09')]))->toBeFalse()
        ->and(Vente::planAnnule($jugement, [Date::parse('2025-03-10')]))->toBeTrue()
        ->and(Vente::planAnnule($jugement, [Date::parse('2026-01-01')]))->toBeTrue()
        ->and(Vente::resolutionDuPlan('Jugement prononçant la RÉSOLUTION du plan de cession et la liquidation'))->toBeTrue()
        ->and(Vente::resolutionDuPlan('Jugement arrêtant un plan de cession'))->toBeFalse();
});

test('la presse compte aux quatre opérations de changement de propriétaire, pour un article pertinent à SIREN lisible', function (string $operation, bool $attendu): void {
    expect(Vente::presse(true, $operation, '853096303'))->toBe($attendu);
})->with([
    ['rachat', true],
    ['acquisition', true],
    ['reprise', true],
    ['cession', true],
    ['prise_participation', false],
    ['levee_de_fonds', false],
]);

test('un article jugé hors sujet, ou sans SIREN, ne prouve rien', function (): void {
    expect(Vente::presse(false, 'rachat', '853096303'))->toBeFalse()
        ->and(Vente::presse(true, 'rachat', ''))->toBeFalse()
        ->and(Vente::presse(true, null, '853096303'))->toBeFalse();
});
