<?php

use App\Domaines\Dirigeants\Ecriture\EcritureDirigeants;
use App\Domaines\Dirigeants\Regles\FicheRne;
use App\Models\Company;
use App\Models\CompanyOfficer;
use App\Models\RneEntreprise;
use App\Models\TacheAvancement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Tests\Support\RnePayload;

/**
 * Rattachement par SIREN des dirigeants et du capital écrits avant l'entreprise (ADR-015).
 */
uses(RefreshDatabase::class);

const TACHE_RATTACHER = 'dirigeants:rattacher';
const SIREN_A_RATTACHER = '552100554';
const SIREN_DEJA_RATTACHE = '732829320';

beforeEach(function (): void {
    Date::setTestNow('2026-11-29 10:00:00');
});

function ecrireSansEntreprise(string $siren, string $nom): void
{
    EcritureDirigeants::ecrire($siren, FicheRne::depuis(RnePayload::fiche([RnePayload::pouvoir($nom, ['Jean'], '30')])), Date::now());
}

test('une entreprise créée plus tard reçoit ses mandats et son capital', function (): void {
    ecrireSansEntreprise(SIREN_A_RATTACHER, 'Dupont');
    $entreprise = Company::factory()->create(['siren' => SIREN_A_RATTACHER]);

    expect(Artisan::call(TACHE_RATTACHER))->toBe(0)
        ->and(CompanyOfficer::query()->sole()->company_id)->toBe($entreprise->id)
        ->and(RneEntreprise::query()->sole()->company_id)->toBe($entreprise->id)
        ->and(Artisan::all()[TACHE_RATTACHER]->bilan()->traites)->toBe(2);

    $entreprise->refresh();

    expect($entreprise->capital)->toEqual(RneEntreprise::query()->sole()->capital)
        ->and($entreprise->capital)->not->toBeNull()
        ->and($entreprise->rne_source)->toBe('rne')
        ->and($entreprise->rne_maj_le?->toDateTimeString())->toBe('2026-11-29 10:00:00');
});

test('le capital d\'une lecture de l\'entreprise plus récente que la ligne du RNE est gardé', function (): void {
    ecrireSansEntreprise(SIREN_A_RATTACHER, 'Dupont');
    $entreprise = Company::factory()->create([
        'siren' => SIREN_A_RATTACHER,
        'capital' => 42,
        'rne_source' => 'rne',
        'rne_maj_le' => '2026-11-29 11:00:00',
    ]);

    Artisan::call(TACHE_RATTACHER);

    expect($entreprise->refresh()->capital)->toEqual(42)
        ->and(RneEntreprise::query()->sole()->company_id)->toBe($entreprise->id);
});

test('un SIREN sans entreprise reste sans company_id, et rien d\'autre ne bouge', function (): void {
    ecrireSansEntreprise(SIREN_A_RATTACHER, 'Dupont');
    $rattache = Company::factory()->create(['siren' => SIREN_DEJA_RATTACHE]);
    ecrireSansEntreprise(SIREN_DEJA_RATTACHE, 'Martin');
    $autre = Company::factory()->create();
    CompanyOfficer::query()->where('siren', SIREN_DEJA_RATTACHE)->update(['company_id' => $autre->id]);

    expect(Artisan::call(TACHE_RATTACHER))->toBe(0)
        ->and(CompanyOfficer::query()->where('siren', SIREN_A_RATTACHER)->sole()->company_id)->toBeNull()
        ->and(CompanyOfficer::query()->where('siren', SIREN_DEJA_RATTACHE)->sole()->company_id)->toBe($autre->id)
        ->and($rattache->id)->not->toBe($autre->id);
});

test('l\'entreprise retirée est rattachée comme les autres', function (): void {
    ecrireSansEntreprise(SIREN_A_RATTACHER, 'Dupont');
    $entreprise = Company::factory()->create(['siren' => SIREN_A_RATTACHER]);
    $entreprise->delete();

    Artisan::call(TACHE_RATTACHER);

    expect(CompanyOfficer::query()->sole()->company_id)->toBe($entreprise->id);
});

test('relancée, elle ne double rien et repart du début', function (): void {
    ecrireSansEntreprise(SIREN_A_RATTACHER, 'Dupont');
    Company::factory()->create(['siren' => SIREN_A_RATTACHER]);

    Artisan::call(TACHE_RATTACHER);

    expect(TacheAvancement::query()->where('tache', TACHE_RATTACHER)->value('position'))->toBeNull()
        ->and(Artisan::call(TACHE_RATTACHER))->toBe(0)
        ->and(Artisan::all()[TACHE_RATTACHER]->bilan()->traites)->toBe(0);
});

test('une entreprise au SIREN mal formé se compte à part sans faire échouer la tâche', function (): void {
    $entreprise = Company::factory()->create(['siren' => '123456789']);
    CompanyOfficer::factory()->create(['siren' => '123456789', 'company_id' => null]);

    expect(Artisan::call(TACHE_RATTACHER))->toBe(0)
        ->and(CompanyOfficer::query()->sole()->company_id)->toBeNull()
        ->and($entreprise->id)->not->toBeNull();
});

test('la tâche déclare la chaîne dirigeants-comptes et aucune dépendance', function (): void {
    $tache = Artisan::all()[TACHE_RATTACHER];

    expect($tache->chaine())->toBe('dirigeants-comptes')
        ->and($tache->apres())->toBe([]);
});
