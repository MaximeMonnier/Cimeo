<?php

use App\Domaines\Procedures\Regles\Etat;
use App\Models\Company;
use App\Models\FinancialData;
use App\Models\HistoriqueTrancheEffectif;
use App\Models\SireneEntreprise;
use App\Models\TacheAvancement;
use App\Models\VendeurPotentiel;
use App\Support\CacheKeys;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;

/*
 * `scores:marquer-difficultes` écrit `companies.health_status`, la marque « fragile » (ADR-016), d'après l'état de
 * procédure et le dernier exercice clos ; le groupe de provenance `scores` dit quand.
 */
uses(RefreshDatabase::class);

const JOUR_DES_DIFFICULTES = '2026-12-03 10:00:00';

beforeEach(function (): void {
    Date::setTestNow(JOUR_DES_DIFFICULTES);
    CarbonImmutable::setTestNow(JOUR_DES_DIFFICULTES);
});

afterEach(function (): void {
    Date::setTestNow();
    CarbonImmutable::setTestNow();
});

/**
 * @param  array<string, mixed>  $remplace
 */
function uneEntrepriseAMarquer(string $siren, array $remplace = []): Company
{
    return Company::factory()->create($remplace + [
        'siren' => $siren, 'health_status' => 'unknown', 'procedure_etat' => null, 'procedure_type' => null, 'is_target' => false,
    ]);
}

function unExerciceClos(string $siren, string $clos, int $resultat, int $capitauxPropres = 1000): FinancialData
{
    return FinancialData::query()->create([
        'siren' => $siren, 'fiscal_year' => (int) substr($clos, 0, 4), 'fiscal_year_end' => $clos, 'revenue' => 100_000,
        'profit' => $resultat, 'equity' => $capitauxPropres,
    ]);
}

function marquerLesDifficultes(): int
{
    return Artisan::call('scores:marquer-difficultes');
}

test('la marque suit la procédure et le dernier exercice', function (array $entreprise, ?int $resultat, string $attendue): void {
    $societe = uneEntrepriseAMarquer('552100554', $entreprise);

    if ($resultat !== null) {
        unExerciceClos('552100554', '2025-12-31', $resultat);
    }

    expect(marquerLesDifficultes())->toBe(0)
        ->and($societe->refresh()->health_status)->toBe($attendue)
        ->and($societe->scores_source)->toBe('calcul')
        ->and($societe->scores_maj_le?->toDateTimeString())->toBe(JOUR_DES_DIFFICULTES);
})->with([
    'liquidation en cours' => [['procedure_etat' => Etat::EN_COURS, 'procedure_type' => Etat::LIQUIDATION, 'is_target' => true], 500, 'liquidation'],
    'plan en cours' => [['procedure_etat' => Etat::SOUS_PLAN, 'procedure_type' => Etat::REDRESSEMENT], 500, 'in_difficulty'],
    'perte au dernier exercice' => [[], -1, 'in_difficulty'],
    'exercice sain' => [[], 500, 'unknown'],
    'sans procédure ni exercice' => [['health_status' => 'in_difficulty'], null, 'unknown'],
]);

test('seul le dernier exercice clos à la date du calcul compte', function (): void {
    $societe = uneEntrepriseAMarquer('552100554');
    unExerciceClos('552100554', '2024-12-31', -1);
    unExerciceClos('552100554', '2025-12-31', 500);
    unExerciceClos('552100554', '2026-12-31', -1);

    marquerLesDifficultes();

    expect($societe->refresh()->health_status)->toBe('unknown');
});

test('une marque inchangée n\'est pas réécrite ; un exercice publié depuis la change', function (): void {
    $saine = uneEntrepriseAMarquer('552100554');
    $changee = uneEntrepriseAMarquer('732829320');
    marquerLesDifficultes();
    $generation = CacheKeys::generationScores();

    Date::setTestNow('2026-12-04 10:00:00');
    CarbonImmutable::setTestNow('2026-12-04 10:00:00');
    marquerLesDifficultes();

    expect($saine->refresh()->scores_maj_le?->toDateTimeString())->toBe(JOUR_DES_DIFFICULTES)
        ->and(CacheKeys::generationScores())->toBe($generation);

    unExerciceClos('732829320', '2025-12-31', -1);
    marquerLesDifficultes();

    expect($changee->refresh()->health_status)->toBe('in_difficulty')
        ->and($changee->scores_maj_le?->toDateTimeString())->toBe('2026-12-04 10:00:00')
        ->and($saine->refresh()->scores_maj_le?->toDateTimeString())->toBe(JOUR_DES_DIFFICULTES)
        ->and(CacheKeys::generationScores())->toBe($generation + 1);
});

test('une marque déjà juste mais jamais écrite par les scores est datée', function (): void {
    $societe = uneEntrepriseAMarquer('552100554', ['scores_source' => null]);

    marquerLesDifficultes();

    expect($societe->refresh()->health_status)->toBe('unknown')
        ->and($societe->scores_source)->toBe('calcul');
});

test('la marque d\'un vendeur suit celle de son entreprise', function (): void {
    HistoriqueTrancheEffectif::query()->create(['siren' => '552100554', 'tranche_effectif' => '12', 'source' => 'sirene', 'debut_le' => '2023-01-01', 'fin_le' => null]);
    SireneEntreprise::query()->forceCreate([
        'siren' => '552100554', 'raison_sociale' => 'Boulangerie', 'categorie_juridique' => '5710', 'code_naf' => '47.11Z', 'est_employeur' => true,
        'tranche_effectif' => '12', 'code_postal' => '75008', 'ville' => 'Paris', 'departement' => '75', 'date_creation' => '2010-01-01',
        'imported_at' => '2026-11-01 00:00:00',
    ]);
    $societe = uneEntrepriseAMarquer('552100554', ['creation_date' => '2010-01-01']);
    unExerciceClos('552100554', '2025-12-31', -1);

    marquerLesDifficultes();
    Artisan::call('scores:calculer-vendeurs');
    $vendeur = VendeurPotentiel::query()->where('siren', '552100554')->firstOrFail();

    expect($societe->refresh()->health_status)->toBe('in_difficulty')
        ->and($vendeur->health_status)->toBe($societe->health_status)
        ->and($vendeur->fragile)->toBe(1);
});

test('une tâche interrompue reprend après la dernière entreprise marquée, sans perte ni double écriture', function (): void {
    $marquee = uneEntrepriseAMarquer('552100554', ['procedure_etat' => Etat::EN_COURS, 'procedure_type' => Etat::LIQUIDATION, 'is_target' => true, 'scores_maj_le' => '2026-12-02 01:30:00']);
    $suivante = uneEntrepriseAMarquer('732829320', ['procedure_etat' => Etat::EN_COURS, 'procedure_type' => Etat::LIQUIDATION, 'is_target' => true]);
    TacheAvancement::query()->create(['tache' => 'scores:marquer-difficultes', 'position' => (string) $marquee->id]);

    marquerLesDifficultes();

    expect($marquee->refresh()->health_status)->toBe('unknown')
        ->and($suivante->refresh()->health_status)->toBe('liquidation')
        ->and(TacheAvancement::query()->where('tache', 'scores:marquer-difficultes')->value('position'))->toBeNull();

    marquerLesDifficultes();

    expect($marquee->refresh()->health_status)->toBe('liquidation');
});
