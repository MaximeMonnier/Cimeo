<?php

use App\Models\BodaccAnnouncement;
use App\Models\Company;
use App\Models\DifficultyReason;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Tests\Support\SchemaEnum;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Date::setTestNow('2026-11-08 10:00:00');
});

/**
 * @param  array<string, mixed>  $colonnes
 */
function annonceAvecTexte(Company $entreprise, ?string $texte, array $colonnes = []): BodaccAnnouncement
{
    return BodaccAnnouncement::query()->create($colonnes + [
        'company_id' => $entreprise->id,
        'siren' => $entreprise->siren,
        'external_id' => uniqid('raison-', true),
        'famille_avis' => 'collective',
        'is_collective_procedure' => true,
        'date' => '2025-03-20',
        'nature_jugement' => "Jugement d'ouverture de liquidation judiciaire",
        'content' => $texte,
    ]);
}

function calculerLesRaisons(): void
{
    expect(Artisan::call('procedures:qualifier-entreprises'))->toBe(0);
}

test('« fraude » est écrite, avec l\'extrait de 200 caractères autour du mot (R4)', function (): void {
    $entreprise = Company::factory()->create();
    annonceAvecTexte($entreprise, str_repeat('x', 100).' fraude '.str_repeat('y', 200));

    calculerLesRaisons();

    $raison = $entreprise->difficultyReasons()->sole();

    expect($raison->reason)->toBe('fraud')
        ->and($raison->confidence)->toBe('0.75')
        ->and($raison->source_type)->toBe('bodacc_annonce')
        ->and($raison->source_excerpt)->toBe('...'.str_repeat('x', 59).' fraude '.str_repeat('y', 133).'...');
});

test('« défaillance d\'exploitation » est écrite, quelle que soit l\'apostrophe (R4)', function (): void {
    $entreprise = Company::factory()->create();
    annonceAvecTexte($entreprise, str_repeat('é', 99).'’ défaillance d’exploitation '.str_repeat('y', 200));

    calculerLesRaisons();

    $raison = $entreprise->difficultyReasons()->sole();

    expect($raison->reason)->toBe('operational_failure')
        ->and($raison->confidence)->toBe('0.95')
        ->and($raison->source_excerpt)->toBe('...'.str_repeat('é', 58).'’ défaillance d’exploitation '.str_repeat('y', 113).'...');
});

test('les tests lisent toutes les valeurs permises de la raison dans les migrations', function (): void {
    expect(SchemaEnum::values('difficulty_reasons', 'reason'))
        ->toContain('insolvency', 'other', 'operational_failure', 'fraud');
});

test('une phrase exacte l\'emporte sur un mot de la même raison, dans la même annonce', function (): void {
    $entreprise = Company::factory()->create();
    annonceAvecTexte($entreprise, 'Endettement ancien, puis surendettement constaté.');

    calculerLesRaisons();

    $raison = $entreprise->difficultyReasons()->sole();

    expect($raison->reason)->toBe('debt_burden')
        ->and($raison->confidence)->toBe('0.95');
});

test('un mot n\'est trouvé qu\'entier, pluriel permis : pas dans un nom propre', function (): void {
    $entreprise = Company::factory()->create();
    annonceAvecTexte($entreprise, 'Société FRAUDET, gérant M. Fraudeau, plan de désendettement.');
    $pluriel = Company::factory()->create();
    annonceAvecTexte($pluriel, 'Plusieurs fraudes établies.');

    calculerLesRaisons();

    expect($entreprise->difficultyReasons()->count())->toBe(0)
        ->and($pluriel->difficultyReasons()->sole()->reason)->toBe('fraud');
});

test('une annonce sans date de parution ne prend pas la place de la première annonce datée', function (): void {
    $entreprise = Company::factory()->create();
    annonceAvecTexte($entreprise, 'Fraude ancienne.', ['date' => null, 'date_jugement' => '2024-01-05']);
    annonceAvecTexte($entreprise, 'Soupçon de fraude.', ['date' => '2025-02-10']);

    calculerLesRaisons();

    $raison = $entreprise->difficultyReasons()->sole();

    expect($raison->detected_date->toDateString())->toBe('2025-02-10')
        ->and($raison->source_excerpt)->toBe('Soupçon de fraude.');
});

test('« cessation des paiements » seule ne donne aucune raison (R7)', function (): void {
    $entreprise = Company::factory()->create();
    annonceAvecTexte($entreprise, 'Date de cessation des paiements : 12 mars 2025. État de cessation des paiements. Cessation de paiements.');

    calculerLesRaisons();

    expect($entreprise->difficultyReasons()->count())->toBe(0);
});

test('« insolvabilité » donne `insolvency` à 0.75', function (): void {
    $entreprise = Company::factory()->create();
    annonceAvecTexte($entreprise, 'Le tribunal constate l\'insolvabilité de la société.');

    calculerLesRaisons();

    $raison = $entreprise->difficultyReasons()->sole();

    expect($raison->reason)->toBe('insolvency')
        ->and($raison->confidence)->toBe('0.75');
});

test('la raison est datée de la parution de la première annonce qui la porte, à la plus haute confiance trouvée (#298)', function (): void {
    $entreprise = Company::factory()->create();
    annonceAvecTexte($entreprise, 'Abus de biens sociaux établi.', ['date' => '2025-06-15']);
    annonceAvecTexte($entreprise, 'Soupçon de fraude.', ['date' => '2025-02-10', 'date_jugement' => '2025-01-05']);

    calculerLesRaisons();

    $raison = $entreprise->difficultyReasons()->sole();

    expect($raison->detected_date->toDateString())->toBe('2025-02-10')
        ->and($raison->source_excerpt)->toBe('Soupçon de fraude.')
        ->and($raison->confidence)->toBe('0.95');
});

test('un mot accentué en majuscules est trouvé', function (): void {
    $entreprise = Company::factory()->create();
    annonceAvecTexte($entreprise, 'DIFFICULTÉS DE TRÉSORERIE PERSISTANTES');

    calculerLesRaisons();

    expect($entreprise->difficultyReasons()->sole()->reason)->toBe('liquidity_crisis');
});

test('une annonce d\'une autre famille est ignorée', function (): void {
    $entreprise = Company::factory()->create();
    annonceAvecTexte($entreprise, 'Soupçon de fraude.', ['famille_avis' => 'modification']);

    calculerLesRaisons();

    expect($entreprise->difficultyReasons()->count())->toBe(0);
});

test('les lignes des anciennes générations sont retirées au recalcul, entreprise par entreprise (R8)', function (): void {
    $entreprise = Company::factory()->create();
    $voisine = Company::factory()->create();
    annonceAvecTexte($entreprise, 'Soupçon de fraude.');
    annonceAvecTexte($voisine, 'Endettement constaté.');
    $entreprise->difficultyReasons()->create(['reason' => 'other', 'source_type' => 'bodacc']);
    $entreprise->difficultyReasons()->create(['reason' => 'structural', 'source_type' => 'bodacc_local'])->delete();

    calculerLesRaisons();

    expect(DifficultyReason::withTrashed()->where('company_id', $entreprise->id)->pluck('reason')->all())->toBe(['fraud'])
        ->and(DifficultyReason::withTrashed()->where('company_id', $voisine->id)->pluck('reason')->all())->toBe(['debt_burden']);
});

test('une annonce nouvelle fait recalculer les raisons', function (): void {
    $entreprise = Company::factory()->create();
    annonceAvecTexte($entreprise, 'Soupçon de fraude.', ['date' => '2025-02-10']);

    calculerLesRaisons();

    Date::setTestNow('2026-11-09 10:00:00');
    annonceAvecTexte($entreprise, 'Endettement constaté.', ['date' => '2025-06-15']);

    calculerLesRaisons();

    $raisons = $entreprise->difficultyReasons()->get()->keyBy('reason');

    expect($raisons->keys()->all())->toEqualCanonicalizing(['fraud', 'debt_burden'])
        ->and($raisons['fraud']->detected_date->toDateString())->toBe('2025-02-10')
        ->and($raisons['debt_burden']->detected_date->toDateString())->toBe('2025-06-15');
});
