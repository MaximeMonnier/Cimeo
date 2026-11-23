<?php

use App\Domaines\Commun\Taches\Bilan;
use App\Domaines\Procedures\Ecriture\AnnoncesProcedures;
use App\Models\BodaccAnnouncement;
use App\Models\Company;
use App\Models\TacheAvancement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Tests\Support\BodaccPayload;

uses(RefreshDatabase::class);

const QUALIFICATION_ENTREPRISES = 'procedures:qualifier-entreprises';
const OUVERTURE_LIQUIDATION = "Jugement d'ouverture de liquidation judiciaire";
const OUVERTURE_REDRESSEMENT = "Jugement d'ouverture d'une procédure de redressement judiciaire";
const OUVERTURE_SAUVEGARDE = "Jugement d'ouverture d'une procédure de sauvegarde";
const CONVERSION_LIQUIDATION = 'Jugement de conversion en liquidation judiciaire';
const PLAN_REDRESSEMENT = 'Jugement de plan de redressement';

beforeEach(function (): void {
    Date::setTestNow('2026-11-08 10:00:00');
});

/**
 * @param  array<string, mixed>  $colonnes
 */
function annonceDeProcedure(Company $entreprise, string $date, ?string $nature, array $colonnes = []): BodaccAnnouncement
{
    return BodaccAnnouncement::query()->create($colonnes + [
        'company_id' => $entreprise->id,
        'siren' => $entreprise->siren,
        'external_id' => uniqid('annonce-', true),
        'famille_avis' => 'collective',
        'is_collective_procedure' => true,
        'date' => $date,
        'nature_jugement' => $nature,
    ]);
}

function qualifierLesEntreprises(): int
{
    return Artisan::call(QUALIFICATION_ENTREPRISES);
}

function bilanQualification(): Bilan
{
    return Artisan::all()[QUALIFICATION_ENTREPRISES]->bilan();
}

/**
 * @return array{bool, string, ?string, ?string, ?string} cible, santé, état, type, date
 */
function etatEcrit(Company $entreprise): array
{
    $ligne = $entreprise->refresh();

    return [
        $ligne->is_target,
        $ligne->health_status,
        $ligne->procedure_etat,
        $ligne->procedure_type,
        $ligne->procedure_date?->toDateString(),
    ];
}

test('une cible sans aucune annonce n\'est plus cible', function (): void {
    $entreprise = Company::factory()->create([
        'siren' => '',
        'is_target' => true,
        'health_status' => 'judicial_recovery',
        'procedure_type' => 'Avis initial',
        'procedure_date' => '2024-01-10',
    ]);

    expect(qualifierLesEntreprises())->toBe(0)
        ->and(etatEcrit($entreprise))->toBe([false, 'unknown', null, null, null]);
});

test('une ouverture de sauvegarde fait une cible, datée du jugement', function (): void {
    $entreprise = Company::factory()->create();
    annonceDeProcedure($entreprise, '2025-03-20', OUVERTURE_SAUVEGARDE, ['date_jugement' => '2025-03-02']);

    qualifierLesEntreprises();

    expect(etatEcrit($entreprise))->toBe([true, 'collective_procedure', 'en_cours', 'sauvegarde', '2025-03-02']);
});

test('une ouverture de redressement sans date de jugement est datée de sa parution', function (): void {
    $entreprise = Company::factory()->create();
    annonceDeProcedure($entreprise, '2025-03-20', OUVERTURE_REDRESSEMENT);

    qualifierLesEntreprises();

    expect(etatEcrit($entreprise))->toBe([true, 'judicial_recovery', 'en_cours', 'redressement', '2025-03-20']);
});

test('une ouverture de liquidation fait une cible en liquidation', function (): void {
    $entreprise = Company::factory()->create();
    annonceDeProcedure($entreprise, '2025-03-20', OUVERTURE_LIQUIDATION);

    qualifierLesEntreprises();

    expect(etatEcrit($entreprise))->toBe([true, 'liquidation', 'en_cours', 'liquidation', '2025-03-20']);
});

test('une conversion en liquidation l\'emporte, l\'ordre étant celui des dates', function (): void {
    $entreprise = Company::factory()->create();
    annonceDeProcedure($entreprise, '2025-06-01', CONVERSION_LIQUIDATION);
    annonceDeProcedure($entreprise, '2025-03-20', OUVERTURE_REDRESSEMENT);

    qualifierLesEntreprises();

    expect(etatEcrit($entreprise))->toBe([true, 'liquidation', 'en_cours', 'liquidation', '2025-06-01']);
});

test('un plan arrêté retire la cible et garde le type', function (): void {
    $entreprise = Company::factory()->create();
    annonceDeProcedure($entreprise, '2025-03-20', OUVERTURE_REDRESSEMENT);
    annonceDeProcedure($entreprise, '2025-09-01', PLAN_REDRESSEMENT);

    qualifierLesEntreprises();

    expect(etatEcrit($entreprise))->toBe([false, 'in_difficulty', 'sous_plan', 'redressement', '2025-09-01']);
});

test('un plan de sortie de crise est un plan', function (): void {
    $entreprise = Company::factory()->create();
    annonceDeProcedure($entreprise, '2025-03-20', "Jugement d'ouverture d'une procédure de traitement de sortie de crise");
    annonceDeProcedure($entreprise, '2025-09-01', 'Jugement de plan de traitement de sortie de crise');

    qualifierLesEntreprises();

    expect(etatEcrit($entreprise))->toBe([false, 'in_difficulty', 'sous_plan', 'sauvegarde', '2025-09-01']);
});

test('la résolution du plan et la liquidation refont une cible, à parution égale et sans date de jugement l\'ordre étant celui des lignes', function (): void {
    $entreprise = Company::factory()->create();
    annonceDeProcedure($entreprise, '2025-03-20', OUVERTURE_REDRESSEMENT);
    annonceDeProcedure($entreprise, '2025-09-01', PLAN_REDRESSEMENT);
    annonceDeProcedure($entreprise, '2025-09-01', 'Jugement prononçant la résolution du plan de redressement et la liquidation judiciaire');

    qualifierLesEntreprises();

    expect(etatEcrit($entreprise))->toBe([true, 'liquidation', 'en_cours', 'liquidation', '2025-09-01']);
});

test('à parution égale, l\'annonce au jugement le plus récent l\'emporte, quel que soit l\'ordre des lignes', function (): void {
    $entreprise = Company::factory()->create();
    annonceDeProcedure($entreprise, '2025-09-01', "Jugement de clôture pour insuffisance d'actif", ['date_jugement' => '2025-08-28']);
    annonceDeProcedure($entreprise, '2025-09-01', OUVERTURE_LIQUIDATION, ['date_jugement' => '2025-08-20']);

    qualifierLesEntreprises();

    expect(etatEcrit($entreprise))->toBe([false, 'unknown', 'close', null, null]);
});

test('une clôture pour insuffisance d\'actif ferme la procédure (R91)', function (): void {
    $entreprise = Company::factory()->create();
    annonceDeProcedure($entreprise, '2024-03-20', OUVERTURE_LIQUIDATION);
    annonceDeProcedure($entreprise, '2025-09-01', "Jugement de clôture pour insuffisance d'actif");

    qualifierLesEntreprises();

    expect(etatEcrit($entreprise))->toBe([false, 'unknown', 'close', null, null]);
});

test('une clôture pour extinction du passif ferme la procédure', function (): void {
    $entreprise = Company::factory()->create();
    annonceDeProcedure($entreprise, '2024-03-20', OUVERTURE_LIQUIDATION);
    annonceDeProcedure($entreprise, '2025-09-01', 'Jugement de clôture pour extinction du passif');

    qualifierLesEntreprises();

    expect(etatEcrit($entreprise))->toBe([false, 'unknown', 'close', null, null]);
});

test('la rétractation d\'un prononcé rend le type d\'avant la conversion', function (): void {
    $entreprise = Company::factory()->create();
    annonceDeProcedure($entreprise, '2025-03-20', OUVERTURE_REDRESSEMENT);
    annonceDeProcedure($entreprise, '2025-06-01', CONVERSION_LIQUIDATION);
    annonceDeProcedure($entreprise, '2025-07-01', 'Rétractation de prononcé de liquidation judiciaire sur tierce opposition');

    qualifierLesEntreprises();

    expect(etatEcrit($entreprise))->toBe([true, 'judicial_recovery', 'en_cours', 'redressement', '2025-07-01']);
});

test('une nature générique se lit au début du complément', function (): void {
    $entreprise = Company::factory()->create();
    annonceDeProcedure($entreprise, '2025-03-20', 'Autre jugement et ordonnance', [
        'complement_jugement' => ' - Ouvre la procédure de redressement - Mandataire judiciaire : X',
    ]);

    qualifierLesEntreprises();

    expect(etatEcrit($entreprise))->toBe([true, 'judicial_recovery', 'en_cours', 'redressement', '2025-03-20']);
});

test('une seule annonce sans effet donne une cible de type inconnu', function (): void {
    $entreprise = Company::factory()->create();
    annonceDeProcedure($entreprise, '2025-03-20', "Dépôt de l'état des créances");

    qualifierLesEntreprises();

    expect(etatEcrit($entreprise))->toBe([true, 'collective_procedure', 'en_cours', 'inconnu', '2025-03-20']);
});

test('une annonce d\'une autre famille est ignorée, même si elle parle de liquidation (R19)', function (): void {
    $entreprise = Company::factory()->create();
    annonceDeProcedure($entreprise, '2025-03-20', OUVERTURE_LIQUIDATION, [
        'famille_avis' => 'modification',
        'content' => 'liquidation judiciaire',
    ]);

    qualifierLesEntreprises();

    expect(etatEcrit($entreprise))->toBe([false, 'unknown', null, null, null]);
});

test('une entreprise saine sans annonce de la famille devient inconnue, jamais saine (R92)', function (): void {
    $entreprise = Company::factory()->healthy()->create();

    qualifierLesEntreprises();

    expect(etatEcrit($entreprise))->toBe([false, 'unknown', null, null, null]);
});

test('la source et la date du calcul sont posées', function (): void {
    $entreprise = Company::factory()->create();
    annonceDeProcedure($entreprise, '2025-03-20', OUVERTURE_LIQUIDATION);

    qualifierLesEntreprises();

    $ligne = $entreprise->refresh();

    expect($ligne->procedure_source)->toBe('bodacc')
        ->and($ligne->procedure_maj_le->toDateTimeString())->toBe('2026-11-08 10:00:00');
});

test('une annonce nouvelle fait recalculer son entreprise, et pas les autres', function (): void {
    $changee = Company::factory()->create();
    $inchangee = Company::factory()->create();
    annonceDeProcedure($changee, '2025-03-20', OUVERTURE_REDRESSEMENT);
    annonceDeProcedure($inchangee, '2025-03-20', OUVERTURE_REDRESSEMENT);
    qualifierLesEntreprises();

    Date::setTestNow('2026-11-09 10:00:00');
    annonceDeProcedure($changee, '2025-06-01', CONVERSION_LIQUIDATION);

    expect(qualifierLesEntreprises())->toBe(0)
        ->and(bilanQualification()->traites)->toBe(1)
        ->and(etatEcrit($changee))->toBe([true, 'liquidation', 'en_cours', 'liquidation', '2025-06-01'])
        ->and($changee->procedure_maj_le->toDateString())->toBe('2026-11-09')
        ->and($inchangee->refresh()->procedure_maj_le->toDateString())->toBe('2026-11-08');
});

test('une annonce rattachée après coup fait recalculer son entreprise', function (): void {
    $entreprise = Company::factory()->create();
    annonceDeProcedure($entreprise, '2025-03-20', OUVERTURE_LIQUIDATION, ['company_id' => null]);
    qualifierLesEntreprises();

    expect(etatEcrit($entreprise))->toBe([false, 'unknown', null, null, null]);

    Date::setTestNow('2026-11-09 10:00:00');
    Artisan::call('procedures:rattacher-annonces');

    expect(qualifierLesEntreprises())->toBe(0)
        ->and(etatEcrit($entreprise))->toBe([true, 'liquidation', 'en_cours', 'liquidation', '2025-03-20']);
});

test('plus d\'un lot est parcouru sans entreprise sautée (R8, R20)', function (): void {
    Company::factory()->count(205)->create();

    expect(qualifierLesEntreprises())->toBe(0)
        ->and(bilanQualification()->traites)->toBe(205)
        ->and(Company::query()->whereNull('procedure_maj_le')->count())->toBe(0)
        ->and(TacheAvancement::query()->where('tache', QUALIFICATION_ENTREPRISES)->value('position'))->toBeNull();
});

test('chaque annonce écrite porte la catégorie du type de son effet', function (): void {
    $categories = [
        OUVERTURE_LIQUIDATION => 'liquidation',
        OUVERTURE_REDRESSEMENT => 'judicial_recovery',
        OUVERTURE_SAUVEGARDE => 'safeguard',
        PLAN_REDRESSEMENT => 'other',
        "Dépôt de l'état des créances" => 'other',
    ];

    foreach (array_keys($categories) as $nature) {
        AnnoncesProcedures::ecrire(BodaccPayload::champsProcedure([
            'jugement' => json_encode(['nature' => $nature, 'date' => '2025-01-06'], JSON_UNESCAPED_UNICODE),
        ]));
    }

    expect(BodaccAnnouncement::query()->orderBy('id')->pluck('category', 'nature_jugement')->all())->toBe($categories);
});
