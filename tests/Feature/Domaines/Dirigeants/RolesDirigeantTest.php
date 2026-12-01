<?php

use App\Domaines\Dirigeants\Regles\DirigeantPrincipal;
use App\Domaines\Dirigeants\Regles\RolesDirigeant;
use App\Models\CompanyOfficer;

/**
 * Fonctions des dirigeants et dirigeant principal (ADR-015).
 */
test('la table recopie, code par code, celle de l\'ADR-015', function (): void {
    $lignes = array_map('trim', explode("\n", (string) file_get_contents(base_path('DECISIONS.md'))));
    $adr = [];

    foreach ($lignes as $ligne) {
        if (preg_match('/^\| (\d+) \| (.+) \| (executive|board|officer|legal) \|$/', $ligne, $champs) === 1) {
            $adr[$champs[1]] = [$champs[2], $champs[3]];
        }
    }

    expect($adr)->toHaveCount(84);

    foreach ($adr as $code => [$libelle, $type]) {
        expect(RolesDirigeant::estConnu((string) $code))->toBeTrue("code {$code} absent")
            ->and(RolesDirigeant::libelle((string) $code))->toBe($libelle)
            ->and(RolesDirigeant::type((string) $code))->toBe($type);
    }
});

test('les fonctions fausses de l\'ancien code sont justes', function (string $code, string $libelle, string $type): void {
    expect(RolesDirigeant::libelle($code))->toBe($libelle)
        ->and(RolesDirigeant::type($code))->toBe($type);
})->with([
    'gérant' => ['30', 'Gérant', 'executive'],
    'liquidateur' => ['40', 'Liquidateur', 'legal'],
    'président de SAS, plus masqué' => ['73', 'Président de SAS', 'executive'],
    'directeur général, plus masqué' => ['53', 'Directeur Général', 'executive'],
    'administrateur' => ['65', 'Administrateur', 'board'],
    'commissaire aux comptes' => ['71', 'Commissaire aux comptes titulaire', 'officer'],
]);

test('un code absent de la table reste en code, libellé « Fonction non reconnue », type board', function (): void {
    expect(RolesDirigeant::estConnu('999'))->toBeFalse()
        ->and(RolesDirigeant::libelle('999'))->toBe('Fonction non reconnue')
        ->and(RolesDirigeant::type('999'))->toBe('board');
});

test('la fonction affichée : libellé tel quel, code de la table traduit, code inconnu ou vide masqué', function (?string $role, ?string $affichee): void {
    expect(RolesDirigeant::affichee($role))->toBe($affichee);
})->with([
    'libellé' => ['Président de SAS', 'Président de SAS'],
    'code de la table' => ['30', 'Gérant'],
    'code inconnu' => ['999', null],
    'vide' => ['  ', null],
    'absent' => [null, null],
]);

test('un libellé retrouve son code, sans casse, accents ni différence d\'apostrophe', function (): void {
    expect(RolesDirigeant::codeDuLibelle('gerant'))->toBe('30')
        ->and(RolesDirigeant::codeDuLibelle('PRÉSIDENT DE SAS'))->toBe('73')
        ->and(RolesDirigeant::codeDuLibelle('Président de l\'EPIC'))->toBe('140')
        ->and(RolesDirigeant::codeDuLibelle('Président de l’EPIC'))->toBe('140')
        ->and(RolesDirigeant::codeDuLibelle('Personne ayant le pouvoir d\'engager à titre habituel la société'))->toBe('66')
        ->and(RolesDirigeant::codeDuLibelle('Gérant  associé'))->toBeNull()
        ->and(RolesDirigeant::codeDuLibelle('Fonction inventée'))->toBeNull();
});

/**
 * @param  array<string, mixed>  $attributs
 */
function mandatDeFonction(int $id, string $code, array $attributs = []): CompanyOfficer
{
    return (new CompanyOfficer)->forceFill($attributs + [
        'id' => $id,
        'role_code' => $code,
        'type' => 'pp',
        'is_active' => true,
        'appointment_date' => '2020-01-01',
    ]);
}

test('le dirigeant principal suit l\'ordre des rangs : président, gérant, directeur général, entrepreneur, autre direction', function (): void {
    $mandats = [
        mandatDeFonction(1, '63'),
        mandatDeFonction(2, '101'),
        mandatDeFonction(3, '53'),
        mandatDeFonction(4, '30'),
        mandatDeFonction(5, '73'),
    ];

    $ordre = [];

    while ($mandats !== []) {
        $principal = DirigeantPrincipal::parmi($mandats);
        $ordre[] = $principal->id;
        $mandats = array_values(array_filter($mandats, fn (CompanyOfficer $mandat): bool => $mandat->id !== $principal->id));
    }

    expect($ordre)->toBe([5, 4, 3, 2, 1]);
});

test('le liquidateur n\'est jamais le dirigeant principal, même seul ou plus ancien', function (): void {
    $liquidateur = mandatDeFonction(1, '40', ['appointment_date' => '2010-01-01']);
    $gerant = mandatDeFonction(2, '30', ['appointment_date' => '2024-01-01']);

    expect(DirigeantPrincipal::parmi([$liquidateur, $gerant])?->id)->toBe(2)
        ->and(DirigeantPrincipal::parmi([$liquidateur]))->toBeNull();
});

test('ni un conseil, ni un contrôle, ni une fonction hors table, ni une personne morale, ni un mandat fermé', function (): void {
    $mandats = [
        mandatDeFonction(1, '65'),
        mandatDeFonction(2, '71'),
        mandatDeFonction(3, '97'),
        mandatDeFonction(4, '999'),
        mandatDeFonction(5, '73', ['type' => 'pm']),
        mandatDeFonction(6, '73', ['is_active' => false]),
        mandatDeFonction(7, ''),
    ];

    expect(DirigeantPrincipal::parmi($mandats))->toBeNull();
});

test('dans un même rang : la date d\'effet la plus ancienne, une date vide en dernier, puis l\'id', function (): void {
    $recent = mandatDeFonction(1, '73', ['appointment_date' => '2022-05-01']);
    $ancien = mandatDeFonction(2, '60', ['appointment_date' => '2015-05-01']);
    $sansDate = mandatDeFonction(3, '73', ['appointment_date' => null]);
    $memeDate = mandatDeFonction(4, '73', ['appointment_date' => '2015-05-01']);

    expect(DirigeantPrincipal::parmi([$recent, $sansDate, $ancien, $memeDate])?->id)->toBe(2)
        ->and(DirigeantPrincipal::parmi([$recent, $sansDate])?->id)->toBe(1)
        ->and(DirigeantPrincipal::parmi([$sansDate, mandatDeFonction(9, '73', ['appointment_date' => null])])?->id)->toBe(3);
});
