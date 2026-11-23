<?php

use App\Models\BodaccAnnouncement;
use App\Models\Company;
use App\Models\ProcedureTimeline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Date::setTestNow('2026-11-08 10:00:00');
});

/**
 * @param  array<string, mixed>  $colonnes
 */
function jugementDeChronologie(Company $entreprise, string $date, ?string $nature, array $colonnes = []): BodaccAnnouncement
{
    return BodaccAnnouncement::factory()->collective()->pourEntreprise($entreprise)->create($colonnes + [
        'date' => $date,
        'nature_jugement' => $nature,
    ]);
}

function reconstruireLaChronologie(): void
{
    expect(Artisan::call('procedures:qualifier-entreprises'))->toBe(0);
}

/**
 * @return list<string>
 */
function typesDeLaChronologie(Company $entreprise): array
{
    return $entreprise->procedureTimeline()->orderBy('event_date')->orderBy('id')->pluck('event_type')->all();
}

test('une ouverture de liquidation donne un jugement de liquidation, et chaque autre ouverture son type', function (): void {
    $entreprise = Company::factory()->create();
    jugementDeChronologie($entreprise, '2025-01-10', "Jugement d'ouverture d'une procédure de sauvegarde");
    jugementDeChronologie($entreprise, '2025-02-10', "Jugement d'ouverture d'une procédure de redressement judiciaire");
    jugementDeChronologie($entreprise, '2025-03-10', "Jugement d'ouverture de liquidation judiciaire");

    reconstruireLaChronologie();

    expect(typesDeLaChronologie($entreprise))->toBe(['safeguard_judgment', 'recovery_judgment', 'liquidation_judgment']);
});

test('une conversion donne un événement de conversion, une résolution et une rétractation le leur', function (): void {
    $entreprise = Company::factory()->create();
    jugementDeChronologie($entreprise, '2025-01-10', 'Jugement de conversion en liquidation judiciaire');
    jugementDeChronologie($entreprise, '2025-02-10', 'Jugement prononçant la résolution du plan de redressement');
    jugementDeChronologie($entreprise, '2025-03-10', 'Rétractation de prononcé de liquidation judiciaire sur tierce opposition');

    reconstruireLaChronologie();

    expect(typesDeLaChronologie($entreprise))->toBe(['procedure_conversion', 'plan_termination', 'other']);
});

test('un plan donne une adoption de plan, et le mot esplanade dans un texte n\'en fait pas (R6)', function (): void {
    $entreprise = Company::factory()->create();
    jugementDeChronologie($entreprise, '2025-01-10', 'Jugement de plan de redressement');
    jugementDeChronologie($entreprise, '2025-02-10', 'Autre jugement et ordonnance', [
        'complement_jugement' => 'Transfert du siège au 12 esplanade du Général',
        'content' => 'Jugement | 12 esplanade du Général',
    ]);

    reconstruireLaChronologie();

    expect(typesDeLaChronologie($entreprise))->toBe(['plan_adoption']);
});

test('une clôture donne une fin de procédure', function (): void {
    $entreprise = Company::factory()->create();
    jugementDeChronologie($entreprise, '2025-01-10', "Jugement de clôture pour insuffisance d'actif");

    reconstruireLaChronologie();

    expect(typesDeLaChronologie($entreprise))->toBe(['procedure_closure']);
});

test('un dépôt de l\'état des créances, ou une annonce d\'une autre famille, ne donne aucun événement', function (): void {
    $entreprise = Company::factory()->create();
    jugementDeChronologie($entreprise, '2025-01-10', "Dépôt de l'état des créances");
    jugementDeChronologie($entreprise, '2025-02-10', "Jugement d'ouverture de liquidation judiciaire", ['famille_avis' => 'modification']);

    reconstruireLaChronologie();

    expect(typesDeLaChronologie($entreprise))->toBe([]);
});

test('un événement est lié à son annonce, d\'où se lisent tribunal et numéro (R14), la dernière pour un jugement republié', function (): void {
    $entreprise = Company::factory()->create();
    jugementDeChronologie($entreprise, '2025-01-10', "Jugement d'ouverture de liquidation judiciaire", [
        'date_jugement' => '2025-01-05',
        'tribunal' => 'Tribunal à rectifier',
        'numero_annonce' => '1233',
    ]);
    $annonce = jugementDeChronologie($entreprise, '2025-01-24', "Jugement d'ouverture de liquidation judiciaire", [
        'date_jugement' => '2025-01-05',
        'tribunal' => 'Tribunal de commerce de Strasbourg',
        'numero_annonce' => '1234',
    ]);

    reconstruireLaChronologie();

    $evenement = $entreprise->procedureTimeline()->with('annonce')->sole();

    expect($evenement->bodacc_announcement_id)->toBe($annonce->id)
        ->and($evenement->annonce->tribunal)->toBe('Tribunal de commerce de Strasbourg')
        ->and($evenement->annonce->numero_annonce)->toBe('1234')
        ->and($evenement->details)->toBe("Jugement d'ouverture de liquidation judiciaire")
        ->and($evenement->source)->toBe('bodacc');
});

test('la date du jugement passe avant la date de parution', function (): void {
    $entreprise = Company::factory()->create();
    jugementDeChronologie($entreprise, '2025-01-20', "Jugement d'ouverture de liquidation judiciaire", ['date_jugement' => '2025-01-05']);
    jugementDeChronologie($entreprise, '2025-03-20', "Jugement de clôture pour insuffisance d'actif");

    reconstruireLaChronologie();

    expect($entreprise->procedureTimeline()->orderBy('event_date')->pluck('event_date')->map->toDateString()->all())
        ->toBe(['2025-01-05', '2025-03-20']);
});

test('une annonce sans aucune date ne donne aucun événement, et la qualification écrit le reste', function (): void {
    $entreprise = Company::factory()->create();
    jugementDeChronologie($entreprise, '2025-01-10', "Jugement d'ouverture de liquidation judiciaire", ['date' => null, 'date_jugement' => null]);
    jugementDeChronologie($entreprise, '2025-03-20', "Jugement de clôture pour insuffisance d'actif");

    reconstruireLaChronologie();

    expect(typesDeLaChronologie($entreprise))->toBe(['procedure_closure']);
});

test('les anciens événements de l\'entreprise sont remplacés, même retirés, et ceux des autres gardés', function (): void {
    $entreprise = Company::factory()->create();
    $voisine = Company::factory()->create(['procedure_maj_le' => '2026-11-08 09:00:00', 'procedure_source' => 'bodacc']);
    jugementDeChronologie($entreprise, '2025-01-10', "Jugement d'ouverture de liquidation judiciaire");

    $ancien = ['event_date' => '2020-01-01', 'event_type' => 'other', 'source' => 'bodacc'];
    $entreprise->procedureTimeline()->create($ancien);
    $entreprise->procedureTimeline()->create($ancien)->delete();
    $evenementVoisin = $voisine->procedureTimeline()->create($ancien);

    reconstruireLaChronologie();

    expect(ProcedureTimeline::withTrashed()->where('company_id', $entreprise->id)->pluck('event_type')->all())
        ->toBe(['liquidation_judgment'])
        ->and($evenementVoisin->fresh())->not->toBeNull();
});
