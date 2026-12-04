<?php

use App\Models\CronRun;
use App\Support\ApresChaineDeNuit;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;

/*
 * Les réchauffages qui suivent la chaîne de nuit partent après sa fin réelle, lue dans `cron_runs`, et au moins
 * toutes les 24 h (#576) : la chaîne n'a pas d'heure de fin fixe.
 */
uses(RefreshDatabase::class);

const RECHAUFFAGES_APRES_LA_CHAINE = ['vendeur:warm', 'cessions:warm-analyse', 'cessions:warm-marche'];

beforeEach(function (): void {
    Date::setTestNow('2026-12-03 10:00:00');
});

afterEach(function (): void {
    Date::setTestNow();
});

/** @return list<Event> l'événement planifié de `$commande` */
function planifie(string $commande): array
{
    app()->forgetInstance(Schedule::class);
    Artisan::call('schedule:list');

    return array_values(array_filter(
        app(Schedule::class)->events(),
        fn (Event $evenement): bool => str_ends_with((string) $evenement->command, $commande),
    ));
}

test('chaque réchauffage qui suit la chaîne est vérifié tous les quarts d\'heure, heure de Paris, et ne part qu\'après elle', function (string $commande): void {
    $evenements = planifie($commande);

    expect($evenements)->toHaveCount(1)
        ->and($evenements[0]->expression)->toBe('*/15 * * * *')
        ->and($evenements[0]->timezone)->toBe('Europe/Paris')
        ->and($evenements[0]->withoutOverlapping)->toBeTrue();

    CronRun::query()->create(['command' => $commande, 'status' => 'success', 'ran_at' => '2026-12-03 07:30:00']);

    expect($evenements[0]->filtersPass(app()))->toBeFalse();

    CronRun::query()->create(['command' => 'taches:enchainer', 'status' => 'failed', 'ran_at' => '2026-12-03 09:45:00']);

    expect($evenements[0]->filtersPass(app()))->toBeTrue();
})->with(RECHAUFFAGES_APRES_LA_CHAINE);

test('un réchauffage repart après chaque fin de la chaîne, et au moins toutes les 24 h', function (array $passages, bool $attendu): void {
    foreach ($passages as [$commande, $statut, $fin]) {
        CronRun::query()->create(['command' => $commande, 'status' => $statut, 'ran_at' => $fin]);
    }

    expect(ApresChaineDeNuit::aRelancer('vendeur:warm'))->toBe($attendu);
})->with([
    'jamais réchauffé' => [[], true],
    'chaîne finie après le dernier réchauffage' => [[['vendeur:warm', 'success', '2026-12-02 11:00:00'], ['taches:enchainer', 'success', '2026-12-03 09:45:00']], true],
    'déjà réchauffé après la chaîne' => [[['taches:enchainer', 'success', '2026-12-03 09:45:00'], ['vendeur:warm', 'success', '2026-12-03 09:50:00']], false],
    'chaîne encore en cours, réchauffé il y a moins de 24 h' => [[['taches:enchainer', 'success', '2026-12-02 09:45:00'], ['vendeur:warm', 'success', '2026-12-02 11:00:00']], false],
    'aucune chaîne finie depuis 24 h' => [[['taches:enchainer', 'success', '2026-12-02 08:00:00'], ['vendeur:warm', 'success', '2026-12-02 09:59:00']], true],
    'réchauffage après la chaîne, mais en échec' => [[['taches:enchainer', 'success', '2026-12-03 09:45:00'], ['vendeur:warm', 'failed', '2026-12-03 09:50:00']], true],
    'un autre réchauffage ne compte pas' => [[['taches:enchainer', 'success', '2026-12-03 09:45:00'], ['cessions:warm-marche', 'success', '2026-12-03 09:50:00']], true],
]);
