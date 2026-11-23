<?php

use App\Domaines\Procedures\Regles\Etat;
use App\Domaines\Procedures\Regles\EtatProcedure;
use App\Models\BodaccAnnouncement;
use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\NaturesJugement;

/*
 * Règle 6 de l'ADR-010 : l'état de procédure s'écrit aussi en SQL, dans le bloc « État de
 * procédure » de `database/audit/mesures-metier.sql`. Différences admises : celles de son en-tête.
 */

uses(RefreshDatabase::class);

const PLAN_SEUL = 'Jugement de plan de redressement';
const RETRACTATION_PRONONCE = 'Rétractation de prononcé de liquidation judiciaire sur tierce opposition';
const OUVERTURE_R = "Jugement d'ouverture d'une procédure de redressement judiciaire";
const CONVERSION_L = 'Jugement de conversion en liquidation judiciaire';
const CLOTURE_IA = "Jugement de clôture pour insuffisance d'actif";
const DEPOT_CREANCES = "Dépôt de l'état des créances";

/**
 * @return list<string> chaque bloc du fichier, sans sa marge
 */
function blocsEtatSql(): array
{
    preg_match_all(
        '/^( *)LEFT JOIN \(SELECT r\.company_id,\n.*?WHERE r\.rang = 1\) e ON e\.company_id = c\.id$/ms',
        (string) file_get_contents(base_path('database/audit/mesures-metier.sql')),
        $trouves,
        PREG_SET_ORDER,
    );

    return array_map(
        fn (array $trouve): string => (string) preg_replace('/^'.$trouve[1].'/m', '', $trouve[0]),
        $trouves,
    );
}

/**
 * @param  list<array{string|null, string|null, 2?: string|null, 3?: string|null}>  $jugements  nature et complément, puis date du jugement et de parution (par défaut : aucune, et le rang dans janvier), du plus ancien au plus récent
 */
function entrepriseAvecJugements(array $jugements): Company
{
    $entreprise = Company::factory()->create();

    foreach ($jugements as $rang => $jugement) {
        [$nature, $complement] = $jugement;
        BodaccAnnouncement::query()->create([
            'company_id' => $entreprise->id,
            'siren' => $entreprise->siren,
            'external_id' => uniqid('parite-', true),
            'famille_avis' => 'collective',
            'is_collective_procedure' => true,
            'date' => $jugement[3] ?? sprintf('2025-01-%02d', $rang + 1),
            'date_jugement' => $jugement[2] ?? null,
            'nature_jugement' => $nature,
            'complement_jugement' => $complement,
            'content' => 'Avis initial | Procédures collectives | '.json_encode(
                array_filter(['nature' => $nature, 'complementJugement' => $complement], fn (?string $valeur): bool => $valeur !== null),
                JSON_UNESCAPED_UNICODE,
            ),
        ]);
    }

    return $entreprise;
}

/**
 * @return array<int, string> l'état selon le SQL, par entreprise
 */
function etatsSelonLeSql(): array
{
    return collect(DB::select('SELECT c.id, e.etat FROM companies c '.blocsEtatSql()[0]))
        ->mapWithKeys(fn (object $ligne): array => [$ligne->id => $ligne->etat === 'cessee' ? Etat::CLOSE : $ligne->etat])
        ->all();
}

function etatSelonLeCode(Company $entreprise): string
{
    $etat = EtatProcedure::calculer($entreprise->bodaccAnnouncements()->get());

    return match ($etat->valeur) {
        Etat::SOUS_PLAN, Etat::CLOSE => $etat->valeur,
        default => $etat->type === Etat::INCONNU ? 'type_inconnu' : $etat->type,
    };
}

test('le bloc d\'état est le même dans les trois mesures', function (): void {
    $blocs = blocsEtatSql();

    expect($blocs)->toHaveCount(3)
        ->and(array_unique($blocs))->toHaveCount(1);
});

test('le SQL rend le même état que le code, pour chaque nature et chaque suite de jugements', function (): void {
    $suites = [
        ...array_map(fn (array $ligne): array => [[$ligne[0], null]], NaturesJugement::AVEC_EFFET),
        ...array_map(fn (array $ligne): array => [[$ligne[0], $ligne[1]]], NaturesJugement::GENERIQUES),
        ...array_map(fn (array $ligne): array => [[$ligne[0], null]], NaturesJugement::SANS_EFFET),
        [[OUVERTURE_R, null], [CONVERSION_L, null], [RETRACTATION_PRONONCE, null]],
        [[OUVERTURE_R, null], [PLAN_SEUL, null], [CONVERSION_L, null], [RETRACTATION_PRONONCE, null]],
        [[OUVERTURE_R, null], [CLOTURE_IA, null], [CONVERSION_L, null], [RETRACTATION_PRONONCE, null]],
        [[OUVERTURE_R, null], [DEPOT_CREANCES, null]],
        [[DEPOT_CREANCES, null], [OUVERTURE_R, null], [DEPOT_CREANCES, null]],
        [[OUVERTURE_R, null], [CLOTURE_IA, null], [DEPOT_CREANCES, null]],
        [[OUVERTURE_R, null], [PLAN_SEUL, null], [DEPOT_CREANCES, null]],
    ];

    $selonLeCode = [];

    foreach ($suites as $jugements) {
        $entreprise = entrepriseAvecJugements($jugements);
        $selonLeCode[$entreprise->id] = etatSelonLeCode($entreprise);
    }

    expect(etatsSelonLeSql())->toEqual($selonLeCode);
});

test('à parution égale, le jugement le plus récent l\'emporte, en code comme en SQL', function (): void {
    $entreprise = entrepriseAvecJugements([
        [CLOTURE_IA, null, '2025-08-28', '2025-09-01'],
        [OUVERTURE_R, null, '2025-08-20', '2025-09-01'],
    ]);

    expect(EtatProcedure::calculer($entreprise->bodaccAnnouncements()->get()))
        ->valeur->toBe(Etat::CLOSE)
        ->and(etatsSelonLeSql())->toBe([$entreprise->id => Etat::CLOSE]);
});

test('à parution égale, une date de jugement absente passe avant une date connue, en code comme en SQL', function (): void {
    $entreprise = entrepriseAvecJugements([
        [CLOTURE_IA, null, '2025-08-28', '2025-09-01'],
        [OUVERTURE_R, null, null, '2025-09-01'],
    ]);

    expect(EtatProcedure::calculer($entreprise->bodaccAnnouncements()->get()))
        ->valeur->toBe(Etat::CLOSE)
        ->and(etatsSelonLeSql())->toBe([$entreprise->id => Etat::CLOSE]);
});

test('un plan sans ouverture connue est de type inconnu, en code comme en SQL', function (): void {
    $entreprise = entrepriseAvecJugements([[PLAN_SEUL, null]]);

    expect(EtatProcedure::calculer($entreprise->bodaccAnnouncements()->get()))
        ->valeur->toBe(Etat::SOUS_PLAN)
        ->type->toBe(Etat::INCONNU)
        ->and(etatsSelonLeSql())->toBe([$entreprise->id => 'sous_plan']);
});

test('une rétractation d\'un prononcé sans conversion est de type inconnu, en code comme en SQL', function (): void {
    $entreprise = entrepriseAvecJugements([[RETRACTATION_PRONONCE, null]]);

    expect(EtatProcedure::calculer($entreprise->bodaccAnnouncements()->get()))
        ->valeur->toBe(Etat::EN_COURS)
        ->type->toBe(Etat::INCONNU)
        ->and(etatsSelonLeSql())->toBe([$entreprise->id => 'type_inconnu']);
});
