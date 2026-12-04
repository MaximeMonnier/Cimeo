<?php

use App\Domaines\Commun\AppelsExternes\Annuaire\ChercherEntreprises;
use App\Domaines\Commun\AppelsExternes\Ban\Geocoder;
use App\Domaines\Commun\AppelsExternes\Bodacc\LireAnnoncesDuJour;
use App\Domaines\Commun\AppelsExternes\DataGouv\LireJeuSirene;
use App\Domaines\Commun\AppelsExternes\Economie\LireJeu;
use App\Domaines\Commun\AppelsExternes\InpiFichiers\TransportFtp;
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
use Saloon\Http\PendingRequest;
use Tests\Support\AppelsExternes\TransportFtpEssai;
use Tests\Support\DataGouvPayload;
use Tests\Support\InseePayload;
use Tests\Support\StocksInpiEssai;

/*
 * Chaîne de nuit (ADR-012, ADR-013, ADR-015, ADR-016) : lire le BODACC, puis rattacher et qualifier, puis les
 * tâches de l'identité, des dirigeants, des comptes et des effectifs, chacune après la qualification, puis les scores.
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

/** Les tâches des dirigeants, des comptes et des effectifs, et celles qu'elles attendent (#534). */
const TACHES_DIRIGEANTS_COMPTES = [
    'comptes:charger-ratios' => ['procedures:qualifier-entreprises', 'identite:charger-stock-sirene'],
    'comptes:charger-stock-inpi' => ['procedures:qualifier-entreprises'],
    'comptes:lire-bilans-pdf' => ['procedures:qualifier-entreprises'],
    'comptes:lire-depots-bodacc' => ['procedures:qualifier-entreprises', 'procedures:lire-annonces-bodacc'],
    'comptes:rattacher' => ['procedures:qualifier-entreprises', 'identite:creer-entreprises-en-attente'],
    'comptes:reprendre-exercices-en-double' => ['procedures:qualifier-entreprises'],
    'dirigeants:charger-stock-rne' => ['procedures:qualifier-entreprises'],
    'dirigeants:completer-annuaire' => ['procedures:qualifier-entreprises'],
    'dirigeants:completer-registre' => ['procedures:qualifier-entreprises', 'dirigeants:rattacher'],
    'dirigeants:rattacher' => ['procedures:qualifier-entreprises', 'identite:creer-entreprises-en-attente'],
    'dirigeants:reprendre-anciens' => ['procedures:qualifier-entreprises', 'dirigeants:rattacher'],
    'effectifs:ecrire-tranches' => ['procedures:qualifier-entreprises', 'identite:charger-stock-sirene'],
];

/** Les tâches des scores, et celles qu'elles attendent (ADR-016). */
const TACHES_DES_SCORES = [
    'scores:calculer-reprise' => ['scores:valoriser'],
    'scores:calculer-vendeurs' => ['scores:calculer-reprise', 'dirigeants:rattacher'],
    'scores:ecrire-ventes' => ['procedures:qualifier-entreprises'],
    'scores:marquer-difficultes' => ['procedures:qualifier-entreprises', 'comptes:rattacher'],
    'scores:valoriser' => ['scores:ecrire-ventes', 'scores:marquer-difficultes', 'comptes:rattacher', 'effectifs:ecrire-tranches'],
];

/** Les appels au RNE, hors de la chaîne, chacun sur son créneau (ADR-015). */
const APPELS_AU_RNE = [
    'dirigeants:rafraichir-modifies' => ['02:00', '07:59'],
    'dirigeants:rafraichir-cibles' => ['08:00', '15:59'],
    'comptes:telecharger-bilans-pdf' => ['16:00', '23:59'],
];

const RATIOS_MODIFIES = '2026-11-01T00:00:00+00:00';

beforeEach(function (): void {
    Date::setTestNow('2026-11-08 10:00:00');
    Sleep::fake(syncWithCarbon: true);
    config(['services.insee.cle' => 'cle-de-test']);
    TacheAvancement::query()->create(['tache' => 'procedures:lire-annonces-bodacc', 'position' => '2026-11-06']);
    // Fichier SIRENE du mois déjà chargé : la tâche lit la fiche du jeu, sans télécharger.
    TacheAvancement::query()->create(['tache' => 'identite:charger-stock-sirene', 'position' => '2026-11-01']);
    // Jeu des ratios déjà chargé, dépôts du BODACC couverts jusqu'à l'avant-veille : un seul jour à lire.
    TacheAvancement::query()->create(['tache' => 'comptes:charger-ratios', 'position' => RATIOS_MODIFIES]);
    TacheAvancement::query()->create(['tache' => 'comptes:lire-depots-bodacc', 'position' => '2026-11-06']);
    // Stocks de l'INPI déjà chargés : chaque tâche liste le serveur, sans télécharger.
    config(['services.inpi_fichiers.utilisateur' => 'utilisateur-essai', 'services.inpi_fichiers.mot_de_passe' => 'mot-de-passe-essai']);
    app()->instance(TransportFtp::class, new TransportFtpEssai([StocksInpiEssai::FORMALITES => 'x', StocksInpiEssai::COMPTES => 'x']));
    TacheAvancement::query()->create(['tache' => 'dirigeants:charger-stock-rne', 'position' => StocksInpiEssai::FORMALITES.'|fini']);
    TacheAvancement::query()->create(['tache' => 'comptes:charger-stock-inpi', 'position' => StocksInpiEssai::COMPTES.'|fini']);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

/**
 * @param  array<class-string, MockResponse|Closure>  $remplace
 */
function servicesDeLaNuit(array $remplace = []): void
{
    MockClient::global($remplace + [
        LireAnnoncesDuJour::class => MockResponse::make(['nhits' => 0, 'records' => []]),
        LireJeuSirene::class => MockResponse::make(DataGouvPayload::jeuSirene()),
        LireJeu::class => MockResponse::make(['metas' => ['default' => ['modified' => RATIOS_MODIFIES]]]),
        ChercherEntreprises::class => MockResponse::make(['results' => []]),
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

test('la chaîne lance les tâches des dirigeants, des comptes, des effectifs et des scores après la qualification', function (): void {
    servicesDeLaNuit();

    expect(Artisan::call('taches:enchainer', ['chaine' => 'nuit']))->toBe(0);

    $statuts = statutsDeLaNuit();
    $rang = array_flip(array_keys($statuts));

    expect($statuts)->toEqual(array_fill_keys([...TACHES_DES_PROCEDURES, ...TACHES_DE_L_IDENTITE, ...array_keys(TACHES_DIRIGEANTS_COMPTES), ...array_keys(TACHES_DES_SCORES)], 'success'))
        ->and(array_slice(array_keys($statuts), 0, 3))->toBe(TACHES_DES_PROCEDURES);

    foreach (TACHES_DIRIGEANTS_COMPTES + TACHES_DES_SCORES as $tache => $avant) {
        expect(Artisan::all()[$tache]->apres())->toBe($avant, $tache);

        foreach ($avant as $dependance) {
            expect($rang[$dependance])->toBeLessThan($rang[$tache], "{$tache} après {$dependance}");
        }
    }
});

test('un échec de l\'Annuaire n\'empêche ni les comptes, ni les effectifs, ni le registre, ni la reprise, qui passe après lui', function (): void {
    Company::factory()->create(['siren' => InseePayload::SIREN, 'is_target' => true]);
    servicesDeLaNuit([ChercherEntreprises::class => MockResponse::make(['erreur' => 'panne'], 500)]);

    expect(Artisan::call('taches:enchainer', ['chaine' => 'nuit']))->toBe(1);

    $statuts = statutsDeLaNuit();
    $rang = array_flip(array_keys($statuts));

    expect($statuts['dirigeants:completer-annuaire'])->toBe('failed')
        ->and($statuts['dirigeants:completer-registre'])->toBe('success')
        ->and($statuts['dirigeants:reprendre-anciens'])->toBe('success')
        ->and($rang['dirigeants:completer-annuaire'])->toBeLessThan($rang['dirigeants:reprendre-anciens'])
        ->and(array_intersect_key($statuts, array_flip(['comptes:charger-ratios', 'comptes:lire-bilans-pdf', 'comptes:lire-depots-bodacc', 'comptes:rattacher', 'dirigeants:rattacher', 'effectifs:ecrire-tranches'])))
        ->toEqual(array_fill_keys(['comptes:charger-ratios', 'comptes:lire-bilans-pdf', 'comptes:lire-depots-bodacc', 'comptes:rattacher', 'dirigeants:rattacher', 'effectifs:ecrire-tranches'], 'success'));
});

test('les appels au RNE ne partent qu\'un à la fois, hors de la chaîne', function (): void {
    $planning = planning();

    foreach (array_keys(APPELS_AU_RNE) as $commande) {
        $evenements = planifiees($planning, $commande);

        expect($evenements)->toHaveCount(1, $commande)
            ->and(Artisan::all()[$commande]->chaine())->toBeNull()
            ->and($evenements[0]->expression)->toBe('5 * * * *')
            ->and($evenements[0]->timezone)->toBe('Europe/Paris')
            ->and($evenements[0]->withoutOverlapping)->toBeTrue()
            ->and($evenements[0]->expiresAt)->toBe(55);
    }
});

test('à chaque heure, un seul appel au RNE part, aucun avant 02:00', function (int $heure): void {
    // Le créneau se lit quand le planning s'enregistre, ce que `schedule:run` refait chaque minute.
    Date::setTestNow(Date::parse(sprintf('2026-11-09 %02d:05:00', $heure), 'Europe/Paris')->utc());
    $planning = planning();
    $partent = array_values(array_filter(
        array_keys(APPELS_AU_RNE),
        fn (string $commande): bool => planifiees($planning, $commande)[0]->filtersPass(app()),
    ));
    $attendu = array_keys(array_filter(
        APPELS_AU_RNE,
        fn (array $creneau): bool => sprintf('%02d:05', $heure) >= $creneau[0] && sprintf('%02d:05', $heure) <= $creneau[1],
    ));

    expect($partent)->toBe($attendu)
        ->and(count($partent))->toBe($heure < 2 ? 0 : 1);
})->with(range(0, 23));

test('une lecture en échec empêche tout le reste', function (): void {
    servicesDeLaNuit([LireAnnoncesDuJour::class => MockResponse::make(['erreur' => 'panne'], 500)]);

    expect(Artisan::call('taches:enchainer', ['chaine' => 'nuit']))->toBe(1)
        ->and(statutsDeLaNuit())->toEqual(['procedures:lire-annonces-bodacc' => 'failed']
            + array_fill_keys([...array_slice(TACHES_DES_PROCEDURES, 1), ...TACHES_DE_L_IDENTITE, ...array_keys(TACHES_DIRIGEANTS_COMPTES), ...array_keys(TACHES_DES_SCORES)], 'ignored'));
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
        ->and(statutsDeLaNuit())->toEqual(array_fill_keys(TACHES_DES_PROCEDURES, 'success') + [
            'identite:charger-stock-sirene' => 'success',
            'identite:completer-registre' => 'success',
            'identite:creer-entreprises-en-attente' => 'failed',
            'identite:geocoder-entreprises' => 'failed',
            'identite:purger-entreprises-retirees' => 'success',
            // Le rattachement attend la création des entreprises, ici en échec sans rien créer ; le registre et la
            // reprise, le rattachement.
            'comptes:rattacher' => 'ignored',
            'dirigeants:rattacher' => 'ignored',
            'dirigeants:completer-registre' => 'ignored',
            'dirigeants:reprendre-anciens' => 'ignored',
            // La marque « fragile » attend le rattachement des comptes, et les autres scores l'attendent : seules les
            // ventes, qui ne lisent que la qualification, passent.
            'scores:ecrire-ventes' => 'success',
            'scores:marquer-difficultes' => 'ignored',
            'scores:valoriser' => 'ignored',
            'scores:calculer-reprise' => 'ignored',
            'scores:calculer-vendeurs' => 'ignored',
        ] + array_fill_keys(['comptes:charger-ratios', 'comptes:charger-stock-inpi', 'comptes:lire-bilans-pdf', 'comptes:lire-depots-bodacc', 'comptes:reprendre-exercices-en-double', 'dirigeants:charger-stock-rne', 'dirigeants:completer-annuaire', 'effectifs:ecrire-tranches'], 'success'));
});

test('des créations en partie refusées par l\'INSEE n\'empêchent ni les rattachements ni les scores', function (): void {
    $refuse = '732829320';
    Rattachement::entreprise(InseePayload::SIREN, 'procedures');
    Rattachement::entreprise($refuse, 'procedures');
    servicesDeLaNuit([
        LireUniteLegale::class => function (PendingRequest $attente) use ($refuse): MockResponse {
            $siren = substr($attente->getRequest()->resolveEndpoint(), strlen('/siren/'));

            return $siren === $refuse
                ? MockResponse::make(InseePayload::erreur(500, 'panne'), 500)
                : MockResponse::make(InseePayload::uniteLegale(['siren' => $siren], ['nicSiegeUniteLegale' => null]));
        },
    ]);

    expect(Artisan::call('taches:enchainer', ['chaine' => 'nuit']))->toBe(1);

    expect(CronRun::query()->where('command', 'identite:creer-entreprises-en-attente')->sole())
        ->status->toBe('failed')
        ->traites->toBe(1)
        ->echecs->toBe(1)
        ->and(statutsDeLaNuit())->toEqual(['identite:creer-entreprises-en-attente' => 'failed']
            + array_fill_keys([...TACHES_DES_PROCEDURES, ...TACHES_DE_L_IDENTITE, ...array_keys(TACHES_DIRIGEANTS_COMPTES), ...array_keys(TACHES_DES_SCORES)], 'success'));
});

test('un catalogue SIRENE injoignable n\'empêche ni les ratios, ni les effectifs, ni les scores : le stock précédent reste', function (): void {
    servicesDeLaNuit([LireJeuSirene::class => MockResponse::make(['erreur' => 'panne'], 500)]);

    expect(Artisan::call('taches:enchainer', ['chaine' => 'nuit']))->toBe(1);

    expect(CronRun::query()->where('command', 'identite:charger-stock-sirene')->sole())
        ->status->toBe('failed')
        ->traites->toBe(0)
        ->echecs->toBe(1)
        ->and(statutsDeLaNuit())->toEqual(['identite:charger-stock-sirene' => 'failed']
            + array_fill_keys([...TACHES_DES_PROCEDURES, ...TACHES_DE_L_IDENTITE, ...array_keys(TACHES_DIRIGEANTS_COMPTES), ...array_keys(TACHES_DES_SCORES)], 'success'));
});
