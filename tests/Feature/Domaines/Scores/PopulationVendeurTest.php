<?php

use App\Domaines\Scores\Regles\PopulationVendeur;
use App\Domaines\Scores\Regles\SocieteDeDetention;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;

/**
 * Qui est un vendeur (`METIER.md`, § Vendeur ; ADR-016).
 *
 * @param  array<string, mixed>  $remplace
 */
function exclusionDuVendeur(array $remplace = []): ?string
{
    $valeurs = $remplace + [
        'enActivite' => true,
        'tranche' => '11',
        'chiffreAffaires' => null,
        'enProcedure' => false,
        'detention' => false,
        'ventes' => [],
        'au' => CarbonImmutable::parse('2026-12-01'),
    ];

    return PopulationVendeur::exclusion(
        $valeurs['enActivite'],
        $valeurs['tranche'],
        $valeurs['chiffreAffaires'],
        $valeurs['enProcedure'],
        $valeurs['detention'],
        $valeurs['ventes'],
        $valeurs['au'],
    );
}

test('une entreprise en activité avec des salariés est un vendeur, sans aucun signal', function (): void {
    expect(exclusionDuVendeur())->toBeNull();
});

test('un chiffre d\'affaires positif suffit sans salarié', function (): void {
    expect(exclusionDuVendeur(['tranche' => 'NN', 'chiffreAffaires' => 1]))->toBeNull()
        ->and(exclusionDuVendeur(['tranche' => null, 'chiffreAffaires' => 250_000]))->toBeNull();
});

test('sans salarié ni chiffre d\'affaires au dernier exercice, l\'entreprise reste hors des vendeurs', function (?string $tranche, ?int $chiffre): void {
    expect(exclusionDuVendeur(['tranche' => $tranche, 'chiffreAffaires' => $chiffre]))->toBe(PopulationVendeur::TROP_PETITE);
})->with([
    'tranche non employeuse' => ['NN', null],
    'tranche à zéro salarié' => ['00', 0],
    'aucune donnée' => [null, null],
    'chiffre négatif' => ['NN', -5],
]);

test('hors activité, en procédure ou société de détention : hors des vendeurs, de toute taille', function (array $remplace, string $motif): void {
    expect(exclusionDuVendeur($remplace + ['tranche' => '41', 'chiffreAffaires' => 9_000_000]))->toBe($motif);
})->with([
    'hors activité' => [['enActivite' => false], PopulationVendeur::HORS_ACTIVITE],
    'en procédure' => [['enProcedure' => true], PopulationVendeur::EN_PROCEDURE],
    'société de détention' => [['detention' => true], PopulationVendeur::DETENTION],
]);

test('une vente de moins de deux ans écarte l\'entreprise, une plus ancienne la laisse', function (): void {
    $au = CarbonImmutable::parse('2026-12-01');

    expect(exclusionDuVendeur(['ventes' => [Date::parse('2025-06-01')]]))->toBe(PopulationVendeur::A_VENDU)
        ->and(exclusionDuVendeur(['ventes' => [Date::parse('2024-12-02')]]))->toBe(PopulationVendeur::A_VENDU)
        ->and(exclusionDuVendeur(['ventes' => [Date::parse('2024-12-01')]]))->toBeNull()
        ->and(exclusionDuVendeur(['ventes' => [Date::parse('2023-01-01')]]))->toBeNull()
        ->and(PopulationVendeur::aVenduDepuisMoinsDeDeuxAns([Date::parse('2023-01-01'), Date::parse('2026-01-01')], $au))->toBeTrue();
});

test('une vente publiée après la date lue n\'existe pas encore ce jour-là', function (): void {
    expect(exclusionDuVendeur(['ventes' => [Date::parse('2025-01-15')], 'au' => CarbonImmutable::parse('2024-11-30')]))->toBeNull();
});

test('la société de détention se reconnaît à sa catégorie juridique ou à son NAF, pointé ou non', function (?string $forme, ?string $naf, bool $attendu): void {
    expect(SocieteDeDetention::est($forme, $naf))->toBe($attendu);
})->with([
    'SCI' => ['6540', '68.20B', true],
    'catégorie hors liste' => ['6551', '69.10Z', false],
    'SCP de notaires non marquée' => ['6551', null, false],
    'holding pointée' => ['5710', '64.20Z', true],
    'holding non pointée' => ['5710', '6420Z', true],
    'gestion de fonds' => ['5499', '66.30Z', true],
    'autre NAF' => ['5710', '64.19Z', false],
    'rien' => [null, null, false],
]);

test('les listes de détention de l\'ancien code sont celles de la règle', function (): void {
    expect(App\Support\SocietePatrimoniale::FORMES_DE_DETENTION)->toBe(SocieteDeDetention::FORMES)
        ->and(App\Support\SocietePatrimoniale::NAF_DE_DETENTION)->toBe(SocieteDeDetention::NAF);
});
