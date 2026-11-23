<?php

use App\Domaines\Commun\AppelsExternes\Ban\Geocoder;
use App\Domaines\Commun\AppelsExternes\Bodacc\LireAnnoncesDuJour;
use App\Domaines\Commun\AppelsExternes\DataGouv\LireJeuSirene;
use App\Domaines\Commun\AppelsExternes\Insee\LireUniteLegale;
use App\Domaines\Commun\Rattachement\Rattachement;
use App\Models\Company;
use App\Models\CronRun;
use App\Models\TacheAvancement;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Support\DataGouvPayload;
use Tests\Support\InseePayload;

/*
 * Chaîne de nuit des procédures et de l'identité (ADR-012, ADR-013) : lire le BODACC, puis
 * rattacher et qualifier, puis les cinq tâches de l'identité, chacune après la qualification.
 */

uses(RefreshDatabase::class);

const TACHES_DES_PROCEDURES = ['procedures:lire-annonces-bodacc', 'procedures:rattacher-annonces', 'procedures:qualifier-entreprises'];

const TACHES_DE_L_IDENTITE = [
    'identite:charger-stock-sirene',
    'identite:completer-registre',
    'identite:creer-entreprises-en-attente',
    'identite:geocoder-entreprises',
    'identite:purger-entreprises-retirees',
];

beforeEach(function (): void {
    Date::setTestNow('2026-11-08 10:00:00');
    Sleep::fake(syncWithCarbon: true);
    config(['services.insee.cle' => 'cle-de-test']);
    TacheAvancement::query()->create(['tache' => 'procedures:lire-annonces-bodacc', 'position' => '2026-11-06']);
    // Fichier SIRENE du mois déjà chargé : la tâche lit la fiche du jeu, sans télécharger.
    TacheAvancement::query()->create(['tache' => 'identite:charger-stock-sirene', 'position' => '2026-11-01']);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * @param  array<class-string, MockResponse>  $remplace
 */
function servicesDeLaNuit(array $remplace = []): void
{
    MockClient::global($remplace + [
        LireAnnoncesDuJour::class => MockResponse::make(['nhits' => 0, 'records' => []]),
        LireJeuSirene::class => MockResponse::make(DataGouvPayload::jeuSirene()),
    ]);
}

/** @return array<string, string> statut de chaque tâche, dans l'ordre de passage */
function statutsDeLaNuit(): array
{
    return CronRun::query()->orderBy('id')->pluck('status', 'command')->all();
}

/**
 * Le planning ne se lit qu'une fois par test : `bootstrap/app.php` ne l'enregistre qu'au premier
 * démarrage d'Artisan du test, et un second appel rendrait un planning vide.
 *
 * @return list<Event>
 */
function planning(): array
{
    // Le planning de `bootstrap/app.php` s'enregistre à chaque démarrage d'Artisan : la migration
    // de la base de test l'a déjà démarré une fois quand ce test passe le premier.
    app()->forgetInstance(Schedule::class);
    Artisan::call('schedule:list');

    return app(Schedule::class)->events();
}

/**
 * @param  list<Event>  $planning
 * @return list<Event> les tâches dont la commande finit par `$commande`
 */
function planifiees(array $planning, string $commande): array
{
    return array_values(array_filter($planning, fn (Event $evenement): bool => str_ends_with((string) $evenement->command, $commande)));
}

test('la chaîne est planifiée chaque jour à 01:15, heure de Paris, sans chevauchement', function (): void {
    $evenements = planifiees(planning(), 'taches:enchainer nuit');

    expect($evenements)->toHaveCount(1)
        ->and($evenements[0]->expression)->toBe('15 1 * * *')
        ->and($evenements[0]->timezone)->toBe('Europe/Paris')
        ->and($evenements[0]->withoutOverlapping)->toBeTrue()
        ->and($evenements[0]->expiresAt)->toBe(720);
});

test('les calculs de minuit partent avant la chaîne, qu\'ils bloqueraient (#480)', function (string $commande): void {
    $midi = '2026-11-08 12:00:00';
    $planning = planning();
    $calcul = planifiees($planning, $commande);

    expect($calcul)->toHaveCount(1)
        ->and($calcul[0]->nextRunDate($midi))->toBeLessThan(planifiees($planning, 'taches:enchainer nuit')[0]->nextRunDate($midi));
})->with([
    'scoring:calculate',
    'vendeur:calculate-scores',
    'vendeur:rebuild-potentiels',
    'valuation:calculate --only-targets --force --no-interaction',
]);

test('la chaîne lit, puis rattache et qualifie, puis lance les cinq tâches de l\'identité', function (): void {
    servicesDeLaNuit();

    expect(Artisan::call('taches:enchainer', ['chaine' => 'nuit']))->toBe(0)
        ->and(statutsDeLaNuit())->toBe(array_fill_keys([...TACHES_DES_PROCEDURES, ...TACHES_DE_L_IDENTITE], 'success'));
});

test('une lecture en échec empêche tout le reste', function (): void {
    servicesDeLaNuit([LireAnnoncesDuJour::class => MockResponse::make(['erreur' => 'panne'], 500)]);

    expect(Artisan::call('taches:enchainer', ['chaine' => 'nuit']))->toBe(1)
        ->and(statutsDeLaNuit())->toBe(['procedures:lire-annonces-bodacc' => 'failed']
            + array_fill_keys([...array_slice(TACHES_DES_PROCEDURES, 1), ...TACHES_DE_L_IDENTITE], 'ignored'));
});

test('un échec de création ou de géocodage n\'empêche ni le rattachement, ni la qualification, ni les autres tâches de l\'identité', function (): void {
    Rattachement::entreprise(InseePayload::SIREN, 'procedures');
    Company::factory()->create([
        'address' => '1 RUE DE LA PAIX',
        'postal_code' => '75002',
        'code_commune' => '75102',
        'latitude' => null,
        'longitude' => null,
    ]);
    servicesDeLaNuit([
        LireUniteLegale::class => MockResponse::make(InseePayload::erreur(500, 'panne'), 500),
        Geocoder::class => MockResponse::make(['erreur' => 'panne'], 500),
    ]);

    expect(Artisan::call('taches:enchainer', ['chaine' => 'nuit']))->toBe(1)
        ->and(statutsDeLaNuit())->toBe(array_fill_keys(TACHES_DES_PROCEDURES, 'success') + [
            'identite:charger-stock-sirene' => 'success',
            'identite:completer-registre' => 'success',
            'identite:creer-entreprises-en-attente' => 'failed',
            'identite:geocoder-entreprises' => 'failed',
            'identite:purger-entreprises-retirees' => 'success',
        ]);
});
