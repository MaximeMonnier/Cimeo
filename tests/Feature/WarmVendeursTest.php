<?php

use App\Console\Commands\WarmVendeursCommand;
use App\Models\CronRun;
use App\Models\HistoriqueTrancheEffectif;
use App\Models\SireneEntreprise;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;

/*
 * `vendeur:warm` réchauffe les pages du module Vendeur après la chaîne de nuit (ADR-016) : leurs clés portent la
 * génération des scores, qu'une écriture du domaine change.
 */
uses(RefreshDatabase::class);

const JOUR_DU_RECHAUFFAGE = '2026-12-03 10:00:00';

beforeEach(function (): void {
    Date::setTestNow(JOUR_DU_RECHAUFFAGE);
    CarbonImmutable::setTestNow(JOUR_DU_RECHAUFFAGE);
});

afterEach(function (): void {
    Date::setTestNow();
    CarbonImmutable::setTestNow();
});

/** @return list<string> les clés de la vue par défaut absentes du cache */
function clesFroides(): array
{
    return array_values(array_filter(WarmVendeursCommand::cles(), fn (string $cle): bool => ! Cache::has($cle)));
}

test('vendeur:warm met en cache chaque page de la vue par défaut', function (): void {
    expect(clesFroides())->toBe(WarmVendeursCommand::cles())
        ->and(Artisan::call('vendeur:warm'))->toBe(0)
        ->and(clesFroides())->toBe([]);
});

test('une écriture des scores périme les pages du module Vendeur', function (): void {
    Artisan::call('vendeur:warm');
    $avant = WarmVendeursCommand::cles();

    HistoriqueTrancheEffectif::query()->create(['siren' => '552100554', 'tranche_effectif' => '12', 'source' => 'sirene', 'debut_le' => '2023-01-01', 'fin_le' => null]);
    SireneEntreprise::query()->forceCreate([
        'siren' => '552100554', 'raison_sociale' => 'Boulangerie', 'categorie_juridique' => '5710', 'code_naf' => '47.11Z', 'est_employeur' => true,
        'tranche_effectif' => '12', 'code_postal' => '75008', 'ville' => 'Paris', 'departement' => '75', 'date_creation' => '2010-01-01',
        'imported_at' => '2026-11-01 00:00:00',
    ]);
    Artisan::call('scores:calculer-vendeurs');

    expect(array_intersect(WarmVendeursCommand::cles(), $avant))->toBe([])
        ->and(clesFroides())->toBe(WarmVendeursCommand::cles());

    Artisan::call('vendeur:warm');

    expect(clesFroides())->toBe([]);
});

test('vendeur:warm est vérifié tous les quarts d\'heure, heure de Paris, et ne part qu\'après la chaîne de nuit', function (): void {
    app()->forgetInstance(Schedule::class);
    Artisan::call('schedule:list');
    $evenements = array_values(array_filter(
        app(Schedule::class)->events(),
        fn (Event $evenement): bool => str_ends_with((string) $evenement->command, 'vendeur:warm'),
    ));

    expect($evenements)->toHaveCount(1)
        ->and($evenements[0]->expression)->toBe('*/15 * * * *')
        ->and($evenements[0]->timezone)->toBe('Europe/Paris')
        ->and($evenements[0]->withoutOverlapping)->toBeTrue();

    CronRun::query()->create(['command' => 'vendeur:warm', 'status' => 'success', 'ran_at' => '2026-12-03 07:30:00']);

    expect($evenements[0]->filtersPass(app()))->toBeFalse();

    CronRun::query()->create(['command' => 'taches:enchainer', 'status' => 'failed', 'ran_at' => '2026-12-03 09:45:00']);

    expect($evenements[0]->filtersPass(app()))->toBeTrue();
});

test('vendeur:warm repart après chaque fin de la chaîne, et au moins toutes les 24 h', function (array $passages, bool $attendu): void {
    foreach ($passages as [$commande, $fin]) {
        CronRun::query()->create(['command' => $commande, 'status' => 'success', 'ran_at' => $fin]);
    }

    expect(WarmVendeursCommand::aRelancer())->toBe($attendu);
})->with([
    'jamais réchauffé' => [[], true],
    'chaîne finie après le dernier réchauffage' => [[['vendeur:warm', '2026-12-02 11:00:00'], ['taches:enchainer', '2026-12-03 09:45:00']], true],
    'déjà réchauffé après la chaîne' => [[['taches:enchainer', '2026-12-03 09:45:00'], ['vendeur:warm', '2026-12-03 09:50:00']], false],
    'chaîne encore en cours, réchauffé il y a moins de 24 h' => [[['taches:enchainer', '2026-12-02 09:45:00'], ['vendeur:warm', '2026-12-02 11:00:00']], false],
    'aucune chaîne finie depuis 24 h' => [[['taches:enchainer', '2026-12-02 08:00:00'], ['vendeur:warm', '2026-12-02 09:59:00']], true],
]);
