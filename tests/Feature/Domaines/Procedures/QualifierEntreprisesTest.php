<?php

use App\Domaines\Commun\Provenance\Provenance;
use App\Domaines\Commun\Taches\Bilan;
use App\Models\BodaccAnnouncement;
use App\Models\Company;
use App\Models\ContactJudiciaire;
use App\Models\DifficultyReason;
use App\Models\ProcedureTimeline;
use App\Models\TacheAvancement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;

uses(RefreshDatabase::class);

const TACHE_QUALIFIER = 'procedures:qualifier-entreprises';

beforeEach(function (): void {
    Date::setTestNow('2026-11-08 09:00:00');
});

function ouvrirUneLiquidation(Company $entreprise, ?string $texte = null): void
{
    BodaccAnnouncement::factory()->collective()->pourEntreprise($entreprise)->create([
        'date' => '2025-03-20',
        'nature_jugement' => "Jugement d'ouverture de liquidation judiciaire",
        'content' => $texte,
    ]);
}

function bilanDeLaTache(): Bilan
{
    return Artisan::all()[TACHE_QUALIFIER]->bilan();
}

test('maintien et date limite des offres de la procédure en cours', function (): void {
    $entreprise = Company::factory()->create();
    $mentions = fn (string $complement, string $date, string $nature) => BodaccAnnouncement::factory()->collective()->pourEntreprise($entreprise)->create([
        'date' => $date,
        'nature_jugement' => $nature,
        'complement_jugement' => $complement,
    ]);
    $mentions("Autorise le maintien de l'activité jusqu'au 31 mars 2019. Date limite de dépôt des offres : 01/03/2019.", '2019-01-15', "Jugement d'ouverture de liquidation judiciaire");
    $mentions('', '2020-06-01', "Jugement de clôture pour insuffisance d'actif");
    $mentions('Date limite de dépôt des offres : 15/06/2026 à 12h00.', '2026-03-10', "Jugement d'ouverture d'une procédure de redressement judiciaire");

    expect(Artisan::call(TACHE_QUALIFIER))->toBe(0)
        ->and($entreprise->refresh()->procedure_maintien_jusqu_au)->toBeNull()
        ->and($entreprise->procedure_offres_avant_le?->toDateString())->toBe('2026-06-15')
        ->and($entreprise->procedure_source)->toBe('bodacc');

    Date::setTestNow('2026-11-09 09:00:00');
    $mentions('', '2026-09-01', 'Jugement de clôture pour extinction du passif');

    expect(Artisan::call(TACHE_QUALIFIER))->toBe(0)
        ->and($entreprise->refresh()->procedure_etat)->toBe('close')
        ->and($entreprise->procedure_offres_avant_le)->toBeNull();
});

test('les entreprises en procédure en cours déjà qualifiées reçoivent maintien et date limite des offres après la migration', function (): void {
    $enCours = Company::factory()->create();
    BodaccAnnouncement::factory()->collective()->pourEntreprise($enCours)->create([
        'date' => '2026-03-10',
        'nature_jugement' => "Jugement d'ouverture de liquidation judiciaire",
        'complement_jugement' => "Autorise le maintien de l'activité jusqu'au 30 juin 2026.",
    ]);
    $close = Company::factory()->create();
    BodaccAnnouncement::factory()->collective()->pourEntreprise($close)->create([
        'date' => '2020-06-01',
        'nature_jugement' => "Jugement de clôture pour insuffisance d'actif",
    ]);
    expect(Artisan::call(TACHE_QUALIFIER))->toBe(0);
    $enCours->forceFill(['procedure_maintien_jusqu_au' => null])->saveQuietly();
    $closeCalculeeLe = $close->refresh()->procedure_maj_le;

    Date::setTestNow('2026-11-09 09:00:00');
    (require database_path('migrations/2026_12_02_000005_recalculer_procedures_en_cours.php'))->up();

    expect(Artisan::call(TACHE_QUALIFIER))->toBe(0)
        ->and($enCours->refresh()->procedure_maintien_jusqu_au?->toDateString())->toBe('2026-06-30')
        ->and($close->refresh()->procedure_maj_le?->toDateTimeString())->toBe($closeCalculeeLe?->toDateTimeString());
});

test('une entreprise écrite par une reprise est recalculée, même si ses annonces sont plus anciennes', function (): void {
    $entreprise = Company::factory()->healthy()->create();
    ouvrirUneLiquidation($entreprise);

    Date::setTestNow('2026-11-08 10:00:00');
    Provenance::ecrire($entreprise, 'procedure', ['health_status' => 'unknown'], 'reprise_lot4', Date::now());

    expect(Artisan::call(TACHE_QUALIFIER))->toBe(0)
        ->and($entreprise->refresh()->is_target)->toBeTrue()
        ->and($entreprise->health_status)->toBe('liquidation')
        ->and($entreprise->procedure_source)->toBe('bodacc');
});

test('une entreprise retirée est calculée aussi', function (): void {
    $entreprise = Company::factory()->create();
    ouvrirUneLiquidation($entreprise);
    $entreprise->delete();

    expect(Artisan::call(TACHE_QUALIFIER))->toBe(0);

    $ligne = Company::withTrashed()->findOrFail($entreprise->id);

    expect($ligne->is_target)->toBeTrue()
        ->and($ligne->procedure_source)->toBe('bodacc');
});

test('une entreprise retirée garde ses événements et ses raisons à la corbeille, et les retrouve au rétablissement', function (): void {
    $entreprise = Company::factory()->create();
    ouvrirUneLiquidation($entreprise, 'Soupçon de fraude.');
    $entreprise->delete();

    expect(Artisan::call(TACHE_QUALIFIER))->toBe(0);

    $retiree = Company::withTrashed()->findOrFail($entreprise->id);

    expect($retiree->procedureTimeline()->count())->toBe(0)
        ->and($retiree->procedureTimeline()->onlyTrashed()->pluck('event_type')->all())->toBe(['liquidation_judgment'])
        ->and($retiree->difficultyReasons()->count())->toBe(0)
        ->and($retiree->difficultyReasons()->onlyTrashed()->pluck('reason')->all())->toBe(['fraud']);

    $retiree->restore();

    expect($retiree->procedureTimeline()->pluck('event_type')->all())->toBe(['liquidation_judgment'])
        ->and($retiree->difficultyReasons()->pluck('reason')->all())->toBe(['fraud']);
});

test('une entreprise en échec est comptée sans arrêter les suivantes, et le passage suivant la reprend', function (): void {
    Company::factory()->count(205)->create();
    $identifiants = Company::query()->orderBy('id')->pluck('id');
    $panne = true;

    Company::saving(function (Company $entreprise) use (&$panne, $identifiants): void {
        if ($panne && $entreprise->id === $identifiants[10]) {
            throw new RuntimeException('panne simulée');
        }
    });

    expect(Artisan::call(TACHE_QUALIFIER))->toBe(1)
        ->and(bilanDeLaTache()->echecs)->toBe(1)
        ->and(bilanDeLaTache()->premiereErreur)->toBe('panne simulée')
        ->and(bilanDeLaTache()->traites)->toBe(204)
        ->and(TacheAvancement::query()->where('tache', TACHE_QUALIFIER)->value('position'))->toBeNull()
        ->and(Company::query()->whereNull('procedure_maj_le')->pluck('id')->all())->toBe([$identifiants[10]]);

    $panne = false;

    expect(Artisan::call(TACHE_QUALIFIER))->toBe(0)
        ->and(bilanDeLaTache()->traites)->toBe(1)
        ->and(Company::query()->whereNull('procedure_maj_le')->count())->toBe(0)
        ->and(TacheAvancement::query()->where('tache', TACHE_QUALIFIER)->value('position'))->toBeNull();
});

test('une panne des contacts garde les anciens contacts et laisse l\'entreprise à recalculer', function (): void {
    $entreprise = Company::factory()->create();
    $annonce = BodaccAnnouncement::factory()->collective()->pourEntreprise($entreprise)->create([
        'date' => '2025-03-20',
        'nature_jugement' => "Jugement d'ouverture de liquidation judiciaire",
        'complement_jugement' => 'Liquidateur : SELARL NOUVELLE, 1 Rue du Test',
    ]);
    $ancien = $entreprise->contactsJudiciaires()->create([
        'bodacc_announcement_id' => $annonce->id,
        'role' => 'liquidateur',
        'nom' => 'SELARL ANCIENNE',
        'designation' => 'SELARL ANCIENNE',
        'date' => '2020-01-01',
    ]);
    $panne = true;

    ContactJudiciaire::creating(function () use (&$panne): void {
        if ($panne) {
            throw new RuntimeException('panne simulée');
        }
    });

    expect(Artisan::call(TACHE_QUALIFIER))->toBe(1)
        ->and($entreprise->refresh()->procedure_maj_le)->toBeNull()
        ->and($entreprise->contactsJudiciaires()->pluck('id')->all())->toBe([$ancien->id]);

    $panne = false;

    expect(Artisan::call(TACHE_QUALIFIER))->toBe(0)
        ->and($entreprise->contactsJudiciaires()->pluck('nom')->all())->toBe(['SELARL NOUVELLE']);
});

test('une panne de la chronologie garde les anciens événements et laisse l\'entreprise à recalculer', function (): void {
    $entreprise = Company::factory()->create();
    ouvrirUneLiquidation($entreprise);
    $ancien = $entreprise->procedureTimeline()->create(['event_type' => 'other', 'event_date' => '2020-01-01', 'source' => 'boamp']);
    $panne = true;

    ProcedureTimeline::creating(function () use (&$panne): void {
        if ($panne) {
            throw new RuntimeException('panne simulée');
        }
    });

    expect(Artisan::call(TACHE_QUALIFIER))->toBe(1)
        ->and($entreprise->refresh()->procedure_maj_le)->toBeNull()
        ->and($entreprise->procedureTimeline()->pluck('id')->all())->toBe([$ancien->id]);

    $panne = false;

    expect(Artisan::call(TACHE_QUALIFIER))->toBe(0)
        ->and($entreprise->procedureTimeline()->pluck('event_type')->all())->toBe(['liquidation_judgment']);
});

test('une panne des raisons garde les anciennes raisons et laisse l\'entreprise à recalculer', function (): void {
    $entreprise = Company::factory()->create();
    ouvrirUneLiquidation($entreprise, 'Soupçon de fraude.');
    $ancienne = $entreprise->difficultyReasons()->create(['reason' => 'other', 'source_type' => 'bodacc']);
    $panne = true;

    DifficultyReason::creating(function () use (&$panne): void {
        if ($panne) {
            throw new RuntimeException('panne simulée');
        }
    });

    expect(Artisan::call(TACHE_QUALIFIER))->toBe(1)
        ->and($entreprise->refresh()->procedure_maj_le)->toBeNull()
        ->and($entreprise->difficultyReasons()->pluck('id')->all())->toBe([$ancienne->id]);

    $panne = false;

    expect(Artisan::call(TACHE_QUALIFIER))->toBe(0)
        ->and($entreprise->difficultyReasons()->pluck('reason')->all())->toBe(['fraud']);
});
