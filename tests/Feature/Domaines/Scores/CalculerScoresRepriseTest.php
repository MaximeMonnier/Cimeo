<?php

use App\Domaines\Scores\Regles\Reprise\Difficultes;
use App\Domaines\Scores\Taches\CalculerScoresReprise;
use App\Models\Company;
use App\Models\DifficultyReason;
use App\Models\FinancialData;
use App\Models\OpportunityScore;
use App\Models\ProcedureTimeline;
use App\Models\TacheAvancement;
use App\Support\CacheKeys;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/*
 * `scores:calculer-reprise` écrit le score reprise de chaque cible (ADR-016) : une ligne par entreprise dans
 * `opportunity_scores`, réécrite seulement si son empreinte change, retirée quand l'entreprise n'est plus cible.
 */
uses(RefreshDatabase::class);

const JOUR_DU_CALCUL_REPRISE = '2026-12-03 10:00:00';

beforeEach(function (): void {
    Date::setTestNow(JOUR_DU_CALCUL_REPRISE);
    CarbonImmutable::setTestNow(JOUR_DU_CALCUL_REPRISE);
});

afterEach(function (): void {
    Date::setTestNow();
    CarbonImmutable::setTestNow();
});

/**
 * Une cible en redressement, sans timeline ni raison, dont rien n'est tiré au hasard.
 *
 * @param  array<string, mixed>  $remplace
 */
function uneCibleAScorer(array $remplace = []): Company
{
    return Company::factory()->create($remplace + [
        'is_target' => true, 'naf_code' => '47.11Z', 'health_status' => 'judicial_recovery', 'tranche_effectif' => '11',
        'effectifs' => 0, 'procedure_date' => null,
    ]);
}

function unEvenementDeProcedure(Company $entreprise, string $jour): void
{
    ProcedureTimeline::query()->create(['company_id' => $entreprise->id, 'event_type' => 'judgment_date', 'event_date' => $jour]);
}

function lancerLeCalculDeLaReprise(): string
{
    Artisan::call('scores:calculer-reprise');

    return Artisan::output();
}

function leScoreReprise(Company $entreprise): ?OpportunityScore
{
    return OpportunityScore::query()->where('company_id', $entreprise->id)->first();
}

test('une cible écrit son score : note, niveau, confiance, détail par critère, recommandation et empreinte', function (): void {
    $entreprise = uneCibleAScorer();
    unEvenementDeProcedure($entreprise, '2026-08-03');
    DifficultyReason::query()->create(['company_id' => $entreprise->id, 'reason' => 'insolvency', 'confidence' => 0.9, 'source_type' => 'bodacc']);

    $sortie = lancerLeCalculDeLaReprise();
    $score = leScoreReprise($entreprise);

    // Secteur 18 (47.11Z) + taille 20 + santé 25 + fraîcheur 14 (4 mois) + difficultés 7 (1 raison grave) = 84.
    expect($score->score)->toBe(84)
        ->and($score->level)->toBe('excellent')
        ->and($score->confidence)->toBe('high')
        ->and(array_keys($score->criteria_details))->toEqualCanonicalizing(['Attractivité du secteur', 'Taille de l\'entreprise', 'Statut de santé', 'Fraîcheur de la procédure', 'Gravité des difficultés'])
        ->and($score->criteria_details['Fraîcheur de la procédure']['details'])->toBe('Dernier événement il y a 4 mois - Récente (< 6 mois)')
        ->and($score->criteria_details['Gravité des difficultés']['details'])->toBe('1 raison(s) - 1 raison identifiée dont 1 grave(s)')
        ->and($score->recommendation)->toContain('Reprise M&A excellente')
        ->and($score->empreinte)->toHaveLength(32)
        ->and($score->calculated_at->toDateTimeString())->toBe('2026-12-03 10:00:00')
        ->and($sortie)->toContain('scores écrits : 1, retirés : 0');
});

test('la fraude est une raison grave, comme l\'insolvabilité, et une valeur que la base accepte', function (string $raison): void {
    $entreprise = uneCibleAScorer();
    DifficultyReason::query()->create(['company_id' => $entreprise->id, 'reason' => $raison, 'confidence' => 0.9, 'source_type' => 'bodacc']);

    lancerLeCalculDeLaReprise();

    expect(DifficultyReason::query()->where('company_id', $entreprise->id)->value('reason'))->toBe($raison)
        ->and(leScoreReprise($entreprise)->criteria_details['Gravité des difficultés'])->toEqual(['score' => 7, 'max' => 10, 'details' => '1 raison(s) - 1 raison identifiée dont 1 grave(s)']);
})->with(Difficultes::RAISONS_GRAVES);

test('la dernière date de la timeline compte, à défaut la date de procédure', function (): void {
    $avecTimeline = uneCibleAScorer(['procedure_date' => '2020-01-01']);
    unEvenementDeProcedure($avecTimeline, '2025-01-10');
    unEvenementDeProcedure($avecTimeline, '2026-10-10');
    unEvenementDeProcedure($avecTimeline, '2024-01-10');
    $sansTimeline = uneCibleAScorer(['procedure_date' => '2026-06-03']);
    $sansDate = uneCibleAScorer();
    $evenementRetire = uneCibleAScorer(['procedure_date' => '2026-06-03']);
    unEvenementDeProcedure($evenementRetire, '2026-11-30');
    ProcedureTimeline::query()->where('company_id', $evenementRetire->id)->delete();

    lancerLeCalculDeLaReprise();

    expect(leScoreReprise($avecTimeline)->criteria_details['Fraîcheur de la procédure']['details'])->toBe('Dernier événement il y a 1 mois - Très récente (< 3 mois) ⭐')
        ->and(leScoreReprise($sansTimeline)->criteria_details['Fraîcheur de la procédure']['details'])->toBe('Dernier événement il y a 6 mois - Moins d\'un an')
        ->and(leScoreReprise($sansDate)->criteria_details['Fraîcheur de la procédure']['details'])->toBe('Aucune timeline disponible')
        ->and(leScoreReprise($evenementRetire)->criteria_details['Fraîcheur de la procédure']['details'])->toBe('Dernier événement il y a 6 mois - Moins d\'un an');
});

test('la confiance compte la timeline, les raisons, la tranche, le secteur et la santé', function (): void {
    $complete = uneCibleAScorer();
    unEvenementDeProcedure($complete, '2026-10-10');
    DifficultyReason::query()->create(['company_id' => $complete->id, 'reason' => 'debt_burden', 'confidence' => 0.9, 'source_type' => 'bodacc']);
    $pauvre = uneCibleAScorer(['tranche_effectif' => null, 'naf_code' => null, 'health_status' => 'unknown']);

    lancerLeCalculDeLaReprise();

    expect(leScoreReprise($complete)->confidence)->toBe('high')
        ->and(leScoreReprise($pauvre)->confidence)->toBe('low');
});

test('l\'analyse financière n\'est recommandée qu\'à une cible sans comptes, rangés par SIREN', function (): void {
    $sansComptes = uneCibleAScorer(['naf_code' => '62.01Z']);
    $avecComptes = uneCibleAScorer(['naf_code' => '62.01Z']);
    FinancialData::factory()->create(['company_id' => $avecComptes->id]);
    $parSiren = uneCibleAScorer(['naf_code' => '62.01Z']);
    FinancialData::factory()->create(['company_id' => null, 'siren' => $parSiren->siren]);

    lancerLeCalculDeLaReprise();

    expect(leScoreReprise($sansComptes)->recommendation)->toContain('Analyse financière recommandée')
        ->and(leScoreReprise($avecComptes)->recommendation)->not->toContain('Analyse financière recommandée')
        ->and(leScoreReprise($parSiren)->recommendation)->not->toContain('Analyse financière recommandée');
});

test('un score est recalculé quand un mois passe (D6)', function (): void {
    $entreprise = uneCibleAScorer();
    unEvenementDeProcedure($entreprise, '2026-09-10');
    lancerLeCalculDeLaReprise();
    $avant = leScoreReprise($entreprise);

    // Le 10 décembre, trois mois entiers sont passés : la fraîcheur change de palier, 15 puis 14 points.
    Date::setTestNow('2026-12-10 10:00:00');
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    $sortie = lancerLeCalculDeLaReprise();
    $apres = leScoreReprise($entreprise);

    expect($avant->criteria_details['Fraîcheur de la procédure']['score'])->toBe(15)
        ->and($apres->criteria_details['Fraîcheur de la procédure']['score'])->toBe(14)
        ->and($apres->score)->toBe($avant->score - 1)
        ->and($apres->empreinte)->not->toBe($avant->empreinte)
        ->and($apres->calculated_at->toDateTimeString())->toBe('2026-12-10 10:00:00')
        ->and($sortie)->toContain('scores écrits : 1, retirés : 0');
});

test('le libellé en mois est réécrit au mois suivant, même quand la note ne change pas', function (): void {
    $entreprise = uneCibleAScorer();
    unEvenementDeProcedure($entreprise, '2026-03-20');
    lancerLeCalculDeLaReprise();
    $avant = leScoreReprise($entreprise);

    Date::setTestNow('2026-12-20 10:00:00');
    CarbonImmutable::setTestNow('2026-12-20 10:00:00');
    lancerLeCalculDeLaReprise();
    $apres = leScoreReprise($entreprise);

    expect($avant->criteria_details['Fraîcheur de la procédure']['details'])->toStartWith('Dernier événement il y a 8 mois')
        ->and($apres->criteria_details['Fraîcheur de la procédure']['details'])->toStartWith('Dernier événement il y a 9 mois')
        ->and($apres->score)->toBe($avant->score);
});

test('un score dont rien ne change est gardé : ni réécrit, ni daté de nouveau', function (): void {
    $entreprise = uneCibleAScorer();
    unEvenementDeProcedure($entreprise, '2026-09-10');
    lancerLeCalculDeLaReprise();
    $generation = CacheKeys::generationScores();
    OpportunityScore::query()->toBase()->update(['calculated_at' => '2020-01-01 00:00:00']);

    $sortie = lancerLeCalculDeLaReprise();

    expect($sortie)->toContain('scores écrits : 0, retirés : 0')
        ->and(leScoreReprise($entreprise)->calculated_at->toDateTimeString())->toBe('2020-01-01 00:00:00')
        ->and(CacheKeys::generationScores())->toBe($generation);
});

test('une donnée qui change réécrit le score, et sa date de création est gardée (R54)', function (): void {
    $entreprise = uneCibleAScorer();
    lancerLeCalculDeLaReprise();
    OpportunityScore::query()->toBase()->update(['created_at' => '2020-01-01 00:00:00', 'calculated_at' => '2020-01-01 00:00:00']);
    $generation = CacheKeys::generationScores();
    Cache::put(CacheKeys::DASHBOARD_STATS, 'périmé');

    $entreprise->update(['health_status' => 'liquidation']);
    lancerLeCalculDeLaReprise();
    $score = leScoreReprise($entreprise);

    expect($score->criteria_details['Statut de santé']['score'])->toBe(12)
        ->and($score->created_at->toDateTimeString())->toBe('2020-01-01 00:00:00')
        ->and($score->calculated_at->toDateTimeString())->toBe('2026-12-03 10:00:00')
        ->and(CacheKeys::generationScores())->toBeGreaterThan($generation)
        ->and(Cache::has(CacheKeys::DASHBOARD_STATS))->toBeFalse()
        ->and(OpportunityScore::query()->count())->toBe(1);
});

test('un score de l\'ancien calcul, sans empreinte, est recalculé', function (): void {
    $entreprise = uneCibleAScorer();
    OpportunityScore::factory()->create(['company_id' => $entreprise->id, 'score' => 50, 'level' => 'low', 'empreinte' => null]);

    lancerLeCalculDeLaReprise();

    expect(leScoreReprise($entreprise)->score)->not->toBe(50)
        ->and(leScoreReprise($entreprise)->empreinte)->not->toBeNull()
        ->and(OpportunityScore::query()->count())->toBe(1);
});

test('le score d\'une entreprise qui n\'est plus cible est retiré', function (): void {
    $reste = uneCibleAScorer();
    $sortie = uneCibleAScorer();
    $supprimee = uneCibleAScorer();
    lancerLeCalculDeLaReprise();
    expect(OpportunityScore::query()->count())->toBe(3);

    $sortie->update(['is_target' => false]);
    $supprimee->delete();
    Cache::put(CacheKeys::DASHBOARD_STATS, 'périmé');
    $texte = lancerLeCalculDeLaReprise();

    expect(OpportunityScore::query()->pluck('company_id')->all())->toBe([$reste->id])
        ->and($texte)->toContain('retirés : 2')
        ->and(Cache::has(CacheKeys::DASHBOARD_STATS))->toBeFalse();
});

test('une entreprise qui n\'est pas cible n\'a pas de score', function (): void {
    uneCibleAScorer(['is_target' => false]);

    expect(lancerLeCalculDeLaReprise())->toContain('scores écrits : 0, retirés : 0')
        ->and(OpportunityScore::query()->count())->toBe(0);
});

test('lots par clé sans cible sautée (R41)', function (): void {
    // Trois lots de 1000 : un parcours par décalage sur une sélection qui rétrécit en sauterait.
    $lignes = [];

    for ($i = 1; $i <= 2001; $i++) {
        $lignes[] = ['siren' => (string) (300_000_000 + $i), 'name' => "Cible {$i}", 'is_target' => true, 'health_status' => 'collective_procedure'];
    }

    foreach (array_chunk($lignes, 500) as $lot) {
        Company::query()->insert($lot);
    }

    $sortie = lancerLeCalculDeLaReprise();

    expect(OpportunityScore::query()->count())->toBe(2001)
        ->and($sortie)->toContain('scores écrits : 2001, retirés : 0')
        ->and(lancerLeCalculDeLaReprise())->toContain('scores écrits : 0, retirés : 0');
});

test('lots par clé sans score sauté, aussi quand le parcours retire ses lignes (R41)', function (): void {
    // 2001 scores dont l'entreprise n'est plus cible : un parcours par décalage sur cette sélection qui rétrécit en sauterait.
    $entreprises = [];

    for ($i = 1; $i <= 2001; $i++) {
        $entreprises[] = ['siren' => (string) (400_000_000 + $i), 'name' => "Ex-cible {$i}", 'is_target' => false];
    }

    foreach (array_chunk($entreprises, 500) as $lot) {
        Company::query()->insert($lot);
    }

    $scores = Company::query()->pluck('id')->map(fn (int $id): array => [
        'company_id' => $id, 'score' => 60, 'level' => 'good', 'confidence' => 'low', 'criteria_details' => '{}',
        'recommendation' => 'ancien', 'calculated_at' => '2026-12-01 00:00:00',
    ])->all();

    foreach (array_chunk($scores, 500) as $lot) {
        OpportunityScore::query()->toBase()->insert($lot);
    }

    $sortie = lancerLeCalculDeLaReprise();

    expect(OpportunityScore::query()->count())->toBe(0)
        ->and($sortie)->toContain('retirés : 2001');
});

test('le nombre de requêtes ne dépend pas du nombre de cibles du lot', function (): void {
    $requetes = function (int $cibles): int {
        OpportunityScore::query()->delete();
        Company::query()->delete();

        for ($i = 0; $i < $cibles; $i++) {
            $entreprise = uneCibleAScorer();
            unEvenementDeProcedure($entreprise, '2026-09-10');
            DifficultyReason::query()->create(['company_id' => $entreprise->id, 'reason' => 'insolvency', 'confidence' => 0.9, 'source_type' => 'bodacc']);
        }

        DB::enableQueryLog();
        DB::flushQueryLog();
        lancerLeCalculDeLaReprise();
        $nombre = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $nombre;
    };

    expect($requetes(12))->toBe($requetes(3));
});

test('une tâche interrompue reprend à sa phase, sans relire les précédentes', function (): void {
    $entreprise = uneCibleAScorer();
    TacheAvancement::query()->create(['tache' => 'scores:calculer-reprise', 'position' => 'sorties:0']);

    lancerLeCalculDeLaReprise();
    expect(OpportunityScore::query()->count())->toBe(0);

    lancerLeCalculDeLaReprise();
    expect(leScoreReprise($entreprise))->not->toBeNull()
        ->and(TacheAvancement::query()->where('tache', 'scores:calculer-reprise')->value('position'))->toBeNull();
});

test('la tâche est hors de la chaîne de nuit', function (): void {
    expect(resolve(CalculerScoresReprise::class)->chaine())->toBeNull();
});
