<?php

use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Dirigeants\Ecriture\EcritureDirigeants;
use App\Domaines\Dirigeants\Regles\FicheRne;
use App\Models\Company;
use App\Models\CompanyOfficer;
use App\Models\RneEntreprise;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\RnePayload;

/**
 * Écriture des dirigeants, du capital et de l'opposition d'après une fiche du RNE (ADR-015).
 */
uses(RefreshDatabase::class);

const SIREN_ECRIT = '552100554';
const AUTRE_SIREN_ECRIT = '732829320';

/**
 * @param  list<array<string, mixed>>  $pouvoirs
 * @param  array<string, mixed>  $description
 * @param  array<string, mixed>  $formality
 */
function ecrireLaFiche(array $pouvoirs, string $le = '2026-11-29 10:00:00', string $siren = SIREN_ECRIT, array $description = [], array $formality = []): void
{
    EcritureDirigeants::ecrire($siren, FicheRne::depuis(RnePayload::fiche($pouvoirs, $description, $formality)), Carbon::parse($le));
}

/**
 * @return \Illuminate\Database\Eloquent\Collection<int, CompanyOfficer>
 */
function mandatsDuSiren(string $siren = SIREN_ECRIT): Illuminate\Database\Eloquent\Collection
{
    return CompanyOfficer::query()->where('siren', $siren)->orderBy('id')->get();
}

test('un mandat de la fiche est créé avec ses colonnes, sa source et sa date', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_ECRIT]);

    ecrireLaFiche([RnePayload::pouvoir('Dupont', ['Jean'], '73', '1965-04', ['dateEffet' => '2018-03-12'])]);

    $mandat = mandatsDuSiren()->sole();

    expect($mandat->company_id)->toBe($entreprise->id)
        ->and($mandat->name)->toBe('Jean Dupont')
        ->and($mandat->personne_cle)->toBe('DUPONT|JEAN|1965-04')
        ->and($mandat->role_code)->toBe('73')
        ->and($mandat->role)->toBe('Président de SAS')
        ->and($mandat->role_type)->toBe('executive')
        ->and($mandat->type)->toBe('pp')
        ->and($mandat->appointment_date->toDateString())->toBe('2018-03-12')
        ->and($mandat->removal_date)->toBeNull()
        ->and($mandat->birth_date->toDateString())->toBe('1965-04-01')
        ->and($mandat->is_active)->toBeTrue()
        ->and($mandat->source)->toBe('rne')
        ->and($mandat->dirigeants_source)->toBe('rne')
        ->and($mandat->dirigeants_maj_le->toDateTimeString())->toBe('2026-11-29 10:00:00')
        ->and($mandat->nationality)->toBeNull()
        ->and($mandat->address)->toBeNull();
});

test('relire la même fiche met le mandat à jour sans le doubler', function (): void {
    ecrireLaFiche([RnePayload::pouvoir('Dupont', ['Jean'], '30', '1965-04', ['dateEffet' => '2018-03-12'])]);
    ecrireLaFiche([RnePayload::pouvoir('Dupont', ['Jean'], '30', '1965-04', ['dateEffet' => '2018-03-12'])], '2026-11-30 10:00:00');

    $mandat = mandatsDuSiren()->sole();

    expect($mandat->is_active)->toBeTrue()
        ->and($mandat->dirigeants_maj_le->toDateTimeString())->toBe('2026-11-30 10:00:00');
});

test('une fonction ou une date corrigée met à jour le mandat reconnu par la personne et le code', function (): void {
    ecrireLaFiche([RnePayload::pouvoir('Dupont', ['Jean'], '30', '1965-04', ['dateEffet' => '2018-03-12'])]);
    ecrireLaFiche([RnePayload::pouvoir('Dupont', ['Jean'], '30', '1965-04', ['dateEffet' => '2019-01-01'])]);

    expect(mandatsDuSiren()->sole()->appointment_date->toDateString())->toBe('2019-01-01');
});

test('un mandat absent de la fiche relue est fermé et gardé, jamais supprimé', function (): void {
    ecrireLaFiche([
        RnePayload::pouvoir('Dupont', ['Jean'], '30'),
        RnePayload::pouvoir('Martin', ['Luc'], '53'),
    ]);

    ecrireLaFiche([RnePayload::pouvoir('Dupont', ['Jean'], '30')], '2026-12-05 08:00:00');

    $parti = mandatsDuSiren()->firstWhere('name', 'Luc Martin');
    $reste = mandatsDuSiren()->firstWhere('name', 'Jean Dupont');

    expect(mandatsDuSiren())->toHaveCount(2)
        ->and($parti->is_active)->toBeFalse()
        ->and($parti->removal_date->toDateString())->toBe('2026-12-05')
        ->and($reste->is_active)->toBeTrue()
        ->and($reste->removal_date)->toBeNull();
});

test('le même mandat qui reparaît rouvre la ligne fermée, un mandat daté autrement s\'ajoute à l\'historique', function (): void {
    ecrireLaFiche([RnePayload::pouvoir('Dupont', ['Jean'], '30', '1965-04', ['dateEffet' => '2018-03-12'])]);
    ecrireLaFiche([], '2026-12-01 08:00:00');

    expect(mandatsDuSiren()->sole()->is_active)->toBeFalse();

    ecrireLaFiche([RnePayload::pouvoir('Dupont', ['Jean'], '30', '1965-04', ['dateEffet' => '2018-03-12'])], '2026-12-02 08:00:00');

    $rouvert = mandatsDuSiren()->sole();

    expect($rouvert->is_active)->toBeTrue()
        ->and($rouvert->removal_date)->toBeNull();

    ecrireLaFiche([], '2026-12-03 08:00:00');
    ecrireLaFiche([RnePayload::pouvoir('Dupont', ['Jean'], '30', '1965-04', ['dateEffet' => '2026-12-03'])], '2026-12-04 08:00:00');

    $mandats = mandatsDuSiren();

    expect($mandats)->toHaveCount(2)
        ->and($mandats[0]->is_active)->toBeFalse()
        ->and($mandats[0]->appointment_date->toDateString())->toBe('2018-03-12')
        ->and($mandats[0]->removal_date->toDateString())->toBe('2026-12-03')
        ->and($mandats[1]->is_active)->toBeTrue()
        ->and($mandats[1]->appointment_date->toDateString())->toBe('2026-12-03');
});

test('deux fonctions d\'une même personne sont deux mandats, deux lignes d\'une même fonction n\'en font qu\'un', function (): void {
    ecrireLaFiche([
        RnePayload::pouvoir('Dupont', ['Jean'], '30'),
        RnePayload::pouvoir('Dupont', ['Jean'], '53'),
        RnePayload::pouvoir('DUPONT', ['jean'], '53'),
    ]);

    expect(mandatsDuSiren()->pluck('role_code')->all())->toBe(['30', '53']);
});

test('un mandat sans code est reconnu par sa fonction', function (): void {
    ecrireLaFiche([RnePayload::pouvoir('Dupont', ['Jean'], '')]);
    ecrireLaFiche([RnePayload::pouvoir('Dupont', ['Jean'], '')]);

    $mandat = mandatsDuSiren()->sole();

    expect($mandat->role_code)->toBeNull()
        ->and($mandat->role)->toBe('Fonction non reconnue')
        ->and($mandat->role_type)->toBe('board');
});

test('un mandat des autres sources se ferme dès qu\'un mandat rne est écrit : une personne n\'y figure qu\'une fois', function (string $source): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_ECRIT]);
    $ancien = CompanyOfficer::factory()->for($entreprise)->create(['name' => 'Jean Dupont', 'source' => $source, 'is_active' => true, 'removal_date' => null]);
    $autreSiren = CompanyOfficer::factory()->for(Company::factory()->create(['siren' => AUTRE_SIREN_ECRIT]))->create(['source' => $source, 'is_active' => true]);

    ecrireLaFiche([RnePayload::pouvoir('Dupont', ['Jean'], '30')], '2026-11-29 10:00:00');

    $ancien->refresh();

    expect($ancien->is_active)->toBeFalse()
        ->and($ancien->removal_date->toDateString())->toBe('2026-11-29')
        ->and($ancien->source)->toBe($source)
        ->and(mandatsDuSiren()->where('is_active', true)->pluck('name')->all())->toBe(['Jean Dupont'])
        ->and($autreSiren->refresh()->is_active)->toBeTrue();
})->with(['recherche_entreprises', 'annuaire', 'inpi', 'inpi_formalites', 'pappers']);

test('une fiche sans mandat ferme les mandats rne mais laisse ceux des autres sources', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_ECRIT]);
    $complement = CompanyOfficer::factory()->for($entreprise)->create(['source' => 'recherche_entreprises', 'is_active' => true]);

    ecrireLaFiche([RnePayload::pouvoir('Dupont', ['Jean'], '30')]);
    CompanyOfficer::query()->whereKey($complement->id)->update(['is_active' => true]);
    ecrireLaFiche([], '2026-12-01 10:00:00');

    expect(mandatsDuSiren()->firstWhere('source', 'rne')->is_active)->toBeFalse()
        ->and($complement->refresh()->is_active)->toBeTrue();
});

test('le capital, la devise et l\'opposition vont à rne_entreprises, le capital à l\'entreprise, avec la source et la date', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_ECRIT, 'capital' => 1]);

    ecrireLaFiche([], description: ['montantCapital' => 25000, 'deviseCapital' => 'EUR'], formality: ['diffusionCommerciale' => false]);

    $ligne = RneEntreprise::query()->where('siren', SIREN_ECRIT)->sole();
    $entreprise->refresh();

    expect($ligne->capital)->toBe(25000)
        ->and($ligne->devise_capital)->toBe('EUR')
        ->and($ligne->opposition_prospection)->toBeTrue()
        ->and($ligne->rne_source)->toBe('rne')
        ->and($ligne->rne_maj_le->toDateTimeString())->toBe('2026-11-29 10:00:00')
        ->and($ligne->company_id)->toBe($entreprise->id)
        ->and($entreprise->capital)->toBe(25000)
        ->and($entreprise->rne_source)->toBe('rne')
        ->and($entreprise->rne_maj_le->toDateTimeString())->toBe('2026-11-29 10:00:00');
});

test('un capital à 0 s\'écrit vide, et le SIREN que le RNE retrouve n\'est plus introuvable', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_ECRIT, 'capital' => 5000]);
    RneEntreprise::query()->create(['siren' => SIREN_ECRIT, 'capital' => 5000, 'rne_introuvable_le' => '2026-10-01 00:00:00']);

    ecrireLaFiche([], description: ['montantCapital' => 0]);

    $ligne = RneEntreprise::query()->where('siren', SIREN_ECRIT)->sole();

    expect($ligne->capital)->toBeNull()
        ->and($ligne->devise_capital)->toBeNull()
        ->and($ligne->opposition_prospection)->toBeFalse()
        ->and($ligne->rne_introuvable_le)->toBeNull()
        ->and($entreprise->refresh()->capital)->toBeNull();
});

test('un SIREN sans entreprise est écrit sans company_id, et aucune entreprise n\'est créée', function (): void {
    ecrireLaFiche([RnePayload::pouvoir('Dupont', ['Jean'], '30')]);

    expect(mandatsDuSiren()->sole()->company_id)->toBeNull()
        ->and(RneEntreprise::query()->where('siren', SIREN_ECRIT)->sole()->company_id)->toBeNull()
        ->and(Company::withTrashed()->count())->toBe(0);
});

test('l\'entreprise retirée garde son dirigeant : elle est rattachée comme les autres', function (): void {
    $entreprise = Company::factory()->create(['siren' => SIREN_ECRIT]);
    $entreprise->delete();

    ecrireLaFiche([RnePayload::pouvoir('Dupont', ['Jean'], '30')]);

    expect(mandatsDuSiren()->sole()->company_id)->toBe($entreprise->id);
});

test('un SIREN mal formé n\'écrit rien', function (): void {
    expect(fn () => ecrireLaFiche([RnePayload::pouvoir('Dupont', ['Jean'], '30')], siren: '123456789'))->toThrow(SirenInvalide::class)
        ->and(CompanyOfficer::query()->count())->toBe(0)
        ->and(RneEntreprise::query()->count())->toBe(0);
});

test('les mandats d\'un autre SIREN ne bougent pas', function (): void {
    ecrireLaFiche([RnePayload::pouvoir('Dupont', ['Jean'], '30')], siren: AUTRE_SIREN_ECRIT);
    ecrireLaFiche([RnePayload::pouvoir('Martin', ['Luc'], '53')]);
    ecrireLaFiche([], '2026-12-01 10:00:00');

    expect(mandatsDuSiren(AUTRE_SIREN_ECRIT)->sole()->is_active)->toBeTrue();
});

test('une erreur en cours d\'écriture laisse le SIREN comme avant', function (): void {
    ecrireLaFiche([RnePayload::pouvoir('Dupont', ['Jean'], '30')]);

    CompanyOfficer::saving(function (): never {
        throw new RuntimeException('disque plein');
    });

    expect(fn () => ecrireLaFiche([RnePayload::pouvoir('Martin', ['Luc'], '53')], '2026-12-01 10:00:00'))->toThrow(RuntimeException::class);

    CompanyOfficer::flushEventListeners();

    expect(mandatsDuSiren())->toHaveCount(1)
        ->and(mandatsDuSiren()->sole()->is_active)->toBeTrue();
});
