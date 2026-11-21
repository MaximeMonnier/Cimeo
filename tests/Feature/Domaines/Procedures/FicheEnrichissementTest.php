<?php

use App\Models\BodaccAnnouncement;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

/**
 * @param  array<string, mixed>  $colonnes
 */
function evenementDeFiche(Company $entreprise, string $date, array $colonnes): void
{
    $annonce = BodaccAnnouncement::query()->create($colonnes + [
        'company_id' => $entreprise->id,
        'siren' => $entreprise->siren,
        'external_id' => uniqid('fiche-', true),
        'famille_avis' => 'collective',
        'is_collective_procedure' => true,
        'date' => $date,
    ]);

    $entreprise->procedureTimeline()->create([
        'event_type' => 'other',
        'event_date' => $date,
        'source' => 'bodacc',
        'bodacc_announcement_id' => $annonce->id,
    ]);
}

function ficheDe(Company $entreprise): TestResponse
{
    return test()->actingAs(User::factory()->create())
        ->getJson("/api/companies/{$entreprise->id}/enrichment")
        ->assertOk();
}

test('la route d\'enrichissement de la fiche rend chaque bloc', function (): void {
    ficheDe(Company::factory()->create())
        ->assertJsonStructure([
            'difficulty_reasons',
            'procedure_timeline',
            'financial_data',
            'officers',
            'valuation',
            'public_contracts',
            'contracts_stats',
            'enrichment_stats',
        ]);
});

test('chaque événement lit son tribunal sur sa propre annonce', function (): void {
    $entreprise = Company::factory()->create();
    evenementDeFiche($entreprise, '2025-01-10', ['tribunal' => 'Tribunal de commerce de Strasbourg']);
    evenementDeFiche($entreprise, '2025-06-10', ['tribunal' => 'Tribunal judiciaire de Colmar']);

    expect(ficheDe($entreprise)->json('procedure_timeline.*.court_name'))
        ->toBe(['Tribunal judiciaire de Colmar', 'Tribunal de commerce de Strasbourg']);
});

test('chaque événement lit son numéro RG dans le complément de son annonce', function (): void {
    $entreprise = Company::factory()->create();
    evenementDeFiche($entreprise, '2025-01-10', ['complement_jugement' => 'Commissaire : Me Martin, 6 rue Dupleix. N° RG : 17/02202.']);
    evenementDeFiche($entreprise, '2025-06-10', ['complement_jugement' => 'Jugement prononçant la liquidation. N°RG 25/00014']);
    evenementDeFiche($entreprise, '2025-09-10', ['complement_jugement' => 'Jugement de clôture pour insuffisance d\'actif']);
    evenementDeFiche($entreprise, '2025-11-10', ['complement_jugement' => 'Jugement de plan. Tribunal de BOURG-EN-BRESSE, RG n° 658/18']);
    evenementDeFiche($entreprise, '2025-12-10', ['complement_jugement' => 'Jugement de conversion. RG 25/00972']);

    expect(ficheDe($entreprise)->json('procedure_timeline.*.case_number'))
        ->toBe(['25/00972', '658/18', null, '25/00014', '17/02202']);
});

test('le numéro RG se lit quelle que soit sa casse et sa ponctuation', function (string $complement, string $attendu): void {
    $entreprise = Company::factory()->create();
    evenementDeFiche($entreprise, '2025-01-10', ['complement_jugement' => $complement]);

    expect(ficheDe($entreprise)->json('procedure_timeline.0.case_number'))->toBe($attendu);
})->with([
    'N° en majuscule' => ['Jugement de plan. RG N° 658/18', '658/18'],
    'minuscules' => ['Jugement de conversion. rg 25/00014', '25/00014'],
    'points' => ['Jugement d\'ouverture. R.G. 25/00014', '25/00014'],
    'deux-points avant n°' => ['Jugement de clôture. RG : n° 25/1', '25/1'],
]);

test('un mot qui finit par rg ne donne pas de numéro', function (): void {
    $entreprise = Company::factory()->create();
    evenementDeFiche($entreprise, '2025-01-10', ['complement_jugement' => 'Tribunal de BOURG 25/00014']);

    expect(ficheDe($entreprise)->json('procedure_timeline.0.case_number'))->toBeNull();
});

test('la fiche lit les annonces de tous ses événements en une seule requête', function (): void {
    $entreprise = Company::factory()->create();
    evenementDeFiche($entreprise, '2025-01-10', ['tribunal' => 'Tribunal de commerce de Strasbourg']);
    evenementDeFiche($entreprise, '2025-06-10', ['tribunal' => 'Tribunal judiciaire de Colmar']);
    evenementDeFiche($entreprise, '2025-09-10', ['tribunal' => 'Tribunal de commerce de Mulhouse']);

    DB::enableQueryLog();
    ficheDe($entreprise);
    $lectures = collect(DB::getQueryLog())
        ->pluck('query')
        ->filter(fn (string $requete): bool => str_starts_with($requete, 'select') && str_contains($requete, 'from `bodacc_announcements`'));

    expect($lectures)->toHaveCount(1)
        ->and($lectures->first())->toStartWith('select `id`, `tribunal`, `complement_jugement` from');
});
