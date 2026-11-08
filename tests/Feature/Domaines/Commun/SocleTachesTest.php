<?php

use App\Domaines\Commun\Taches\Tache;
use App\Models\Company;
use App\Models\TacheAvancement;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Tests\Support\Taches\TacheParCleEssai;
use Tests\Support\Taches\TacheParJourEssai;
use Tests\Support\Taches\TacheQuiEchoueEssai;
use Tests\Support\Taches\TacheQuiLeveEssai;

uses(RefreshDatabase::class);

/**
 * @template T of Tache
 *
 * @param  T  $tache
 * @return T
 */
function tacheEnregistree(Tache $tache): Tache
{
    app(Kernel::class)->registerCommand($tache);

    return $tache;
}

function tacheParCle(?Closure $selection = null): TacheParCleEssai
{
    return tacheEnregistree(new TacheParCleEssai($selection ?? fn () => Company::query()));
}

function tacheParJour(string $premierJour, string $dernierJour, string $fuseau = 'UTC'): TacheParJourEssai
{
    return tacheEnregistree(new TacheParJourEssai(
        CarbonImmutable::parse($premierJour, $fuseau),
        CarbonImmutable::parse($dernierJour, $fuseau),
    ));
}

/**
 * @return list<int>
 */
function cinqEntreprisesSansEffectif(): array
{
    return Company::factory()->count(5)->create(['effectifs' => 0])->modelKeys();
}

/**
 * @return list<int>
 */
function effectifsDesEntreprises(): array
{
    return Company::query()->orderBy('id')->pluck('effectifs')->all();
}

test('une tâche interrompue reprend au lot suivant le dernier lot fini, sans perte ni double écriture', function (): void {
    $cles = cinqEntreprisesSansEffectif();
    $tache = tacheParCle();
    $tache->lotQuiLeve = 2;

    expect(Artisan::call('essai:par-cle'))->toBe(1)
        ->and($tache->bilan()->traites)->toBe(2)
        ->and(TacheAvancement::query()->where('tache', 'essai:par-cle')->value('position'))->toBe((string) $cles[1])
        ->and(effectifsDesEntreprises())->toBe([1, 1, 0, 0, 0]);

    $tache->lotQuiLeve = null;

    expect(Artisan::call('essai:par-cle'))->toBe(0)
        ->and($tache->lots)->toBe([[$cles[2], $cles[3]], [$cles[4]]])
        ->and(effectifsDesEntreprises())->toBe([1, 1, 1, 1, 1]);
});

test('le parcours ne saute aucune ligne quand chaque lot écrit la colonne qui sert de filtre', function (): void {
    $cles = cinqEntreprisesSansEffectif();
    $tache = tacheParCle(fn () => Company::query()->where('effectifs', 0));

    expect(Artisan::call('essai:par-cle'))->toBe(0)
        ->and($tache->lots)->toBe(array_chunk($cles, 2))
        ->and(effectifsDesEntreprises())->toBe([1, 1, 1, 1, 1]);
});

test('le parcours ne saute aucune ligne quand la sélection reçue est déjà triée sur une autre colonne', function (): void {
    $cles = Company::factory()->count(5)->sequence(fn ($suite) => ['siren' => '10000000'.$suite->index])
        ->create(['effectifs' => 0])->modelKeys();
    $tache = tacheParCle(fn () => Company::query()->orderByDesc('siren'));

    expect(Artisan::call('essai:par-cle'))->toBe(0)
        ->and($tache->lots)->toBe(array_chunk($cles, 2))
        ->and(effectifsDesEntreprises())->toBe([1, 1, 1, 1, 1]);
});

test('un parcours terminé repart du début au passage suivant', function (): void {
    $cles = cinqEntreprisesSansEffectif();
    $tache = tacheParCle();

    Artisan::call('essai:par-cle');

    expect(TacheAvancement::query()->where('tache', 'essai:par-cle')->value('position'))->toBeNull();

    Artisan::call('essai:par-cle');

    expect($tache->lots)->toBe(array_chunk($cles, 2))
        ->and(effectifsDesEntreprises())->toBe([2, 2, 2, 2, 2]);
});

test('sans position, les jours à couvrir partent du premier jour et s\'arrêtent au dernier inclus', function (): void {
    $tache = tacheParJour('2026-11-01', '2026-11-03');

    Artisan::call('essai:par-jour');

    expect($tache->jours)->toBe(['2026-11-01', '2026-11-02', '2026-11-03'])
        ->and(TacheAvancement::query()->where('tache', 'essai:par-jour')->value('position'))->toBe('2026-11-03');
});

test('les jours à couvrir partent du lendemain du dernier jour couvert, sans trou après un passage manqué', function (): void {
    $tache = tacheParJour('2026-11-01', '2026-11-02');

    Artisan::call('essai:par-jour');

    $tache->dernierJour = CarbonImmutable::parse('2026-11-06');
    Artisan::call('essai:par-jour');

    expect($tache->jours)->toBe(['2026-11-03', '2026-11-04', '2026-11-05', '2026-11-06']);
});

test('tous les jours déjà couverts, le passage ne couvre rien', function (): void {
    $tache = tacheParJour('2026-11-01', '2026-11-02');

    Artisan::call('essai:par-jour');
    Artisan::call('essai:par-jour');

    expect($tache->jours)->toBe([]);
});

test('le dernier jour couvert se relit dans le fuseau des dates demandées', function (): void {
    $tache = tacheParJour('2026-11-01', '2026-11-01', 'Europe/Paris');

    Artisan::call('essai:par-jour');

    $tache->dernierJour = CarbonImmutable::parse('2026-11-02', 'Europe/Paris');
    Artisan::call('essai:par-jour');

    expect($tache->jours)->toBe(['2026-11-02']);
});

test('un échec compté sort en code 1 et garde le premier message', function (): void {
    Log::spy();
    $tache = tacheEnregistree(new TacheQuiEchoueEssai);

    expect(Artisan::call('essai:echoue'))->toBe(1)
        ->and(Artisan::output())->toContain('traités : 1, échecs : 2')
        ->and($tache->bilan()->traites)->toBe(1)
        ->and($tache->bilan()->echecs)->toBe(2)
        ->and($tache->bilan()->premiereErreur)->toBe('première cause');

    Log::shouldHaveReceived('warning')->with('Tâche essai:echoue : échec', ['motif' => 'première cause', 'ligne' => 7])->once();
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $contexte): bool => $message === 'Tâche essai:echoue : échec'
        && $contexte['motif'] === 'seconde cause'
        && $contexte['exception'] instanceof RuntimeException)->once();
});

test('une exception levée dans executer est comptée, journalisée avec sa trace, et sort en code 1', function (): void {
    Log::spy();
    $tache = tacheEnregistree(new TacheQuiLeveEssai);

    expect(Artisan::call('essai:leve'))->toBe(1)
        ->and($tache->bilan()->echecs)->toBe(1)
        ->and($tache->bilan()->premiereErreur)->toBe('tout casse');

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $contexte): bool => $message === 'Tâche essai:leve : échec'
        && $contexte['motif'] === 'tout casse'
        && $contexte['exception'] instanceof RuntimeException)->once();
});

test('aucun échec sort en code 0', function (): void {
    cinqEntreprisesSansEffectif();
    $tache = tacheParCle();

    expect(Artisan::call('essai:par-cle'))->toBe(0)
        ->and(Artisan::output())->toContain('traités : 5, échecs : 0')
        ->and($tache->bilan()->traites)->toBe(5)
        ->and($tache->bilan()->echecs)->toBe(0)
        ->and($tache->bilan()->premiereErreur)->toBeNull();
});

test('--depuis-le-debut efface la position', function (): void {
    $cles = cinqEntreprisesSansEffectif();
    TacheAvancement::query()->create(['tache' => 'essai:par-cle', 'position' => (string) $cles[3]]);
    $tache = tacheParCle();
    $tache->lotQuiLeve = 1;

    Artisan::call('essai:par-cle', ['--depuis-le-debut' => true]);

    expect($tache->lots)->toBe([[$cles[0], $cles[1]]])
        ->and(TacheAvancement::query()->where('tache', 'essai:par-cle')->exists())->toBeFalse();
});

test('le bilan repart de zéro à chaque passage', function (): void {
    cinqEntreprisesSansEffectif();
    $tache = tacheParCle();
    $tache->lotQuiLeve = 1;

    Artisan::call('essai:par-cle');

    $tache->lotQuiLeve = null;
    Artisan::call('essai:par-cle');

    expect($tache->bilan()->traites)->toBe(5)
        ->and($tache->bilan()->echecs)->toBe(0)
        ->and($tache->bilan()->premiereErreur)->toBeNull();
});
