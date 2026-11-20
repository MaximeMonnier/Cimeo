<?php

use App\Domaines\Commun\AppelsExternes\Bodacc\LireAnnoncesDuJour;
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

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Date::setTestNow('2026-11-08 10:00:00');
    Sleep::fake(syncWithCarbon: true);
    TacheAvancement::query()->create(['tache' => 'procedures:lire-annonces-bodacc', 'position' => '2026-11-06']);
});

afterEach(function (): void {
    MockClient::destroyGlobal();
});

test('la chaîne est planifiée chaque jour à 21:00, heure de Paris, sans chevauchement', function (): void {
    // Le planning de `bootstrap/app.php` ne s'enregistre qu'au démarrage d'Artisan.
    Artisan::call('schedule:list');

    $evenements = collect(app(Schedule::class)->events())
        ->filter(fn (Event $evenement): bool => str_ends_with((string) $evenement->command, 'taches:enchainer procedures'))
        ->values();

    expect($evenements)->toHaveCount(1)
        ->and($evenements[0]->expression)->toBe('0 21 * * *')
        ->and($evenements[0]->timezone)->toBe('Europe/Paris')
        ->and($evenements[0]->withoutOverlapping)->toBeTrue()
        ->and($evenements[0]->expiresAt)->toBe(720);
});

test('la chaîne lance la lecture, le rattachement puis la qualification', function (): void {
    MockClient::global([LireAnnoncesDuJour::class => MockResponse::make(['nhits' => 0, 'records' => []])]);

    expect(Artisan::call('taches:enchainer', ['chaine' => 'procedures']))->toBe(0)
        ->and(CronRun::query()->orderBy('id')->pluck('status', 'command')->all())->toBe([
            'procedures:lire-annonces-bodacc' => 'success',
            'procedures:rattacher-annonces' => 'success',
            'procedures:qualifier-entreprises' => 'success',
        ]);
});

test('une lecture en échec empêche le rattachement et la qualification', function (): void {
    MockClient::global([LireAnnoncesDuJour::class => MockResponse::make(['erreur' => 'panne'], 500)]);

    expect(Artisan::call('taches:enchainer', ['chaine' => 'procedures']))->toBe(1)
        ->and(CronRun::query()->orderBy('id')->pluck('status', 'command')->all())->toBe([
            'procedures:lire-annonces-bodacc' => 'failed',
            'procedures:rattacher-annonces' => 'ignored',
            'procedures:qualifier-entreprises' => 'ignored',
        ]);
});
