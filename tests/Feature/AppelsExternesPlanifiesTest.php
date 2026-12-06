<?php

use Illuminate\Support\Facades\Date;

/*
 * Hors production, les tâches planifiées qui appellent l'extérieur ne partent pas : le développement
 * partage les clés et les quotas de la production (#481). Chacune est placée à une heure UTC où ses
 * autres filtres (plage horaire) passent : seul l'interrupteur décide.
 */

dataset('taches qui appellent l\'exterieur', [
    ['taches:enchainer nuit', '00:15:00'],
    ['dirigeants:rafraichir-modifies', '02:05:00'],
    ['dirigeants:rafraichir-cibles', '09:05:00'],
    ['comptes:telecharger-bilans-pdf', '17:05:00'],
    ['presse:relever', '05:30:00'],
    ['presse:analyser', '05:45:00'],
    ['presse:rattacher --limite=200', '06:45:00'],
    ['listings:scrape --source=all', '06:00:00'],
    ['listings:resolve-sirens --source=all --limit=200', '07:00:00'],
    ['listings:geocode --limit=300', '07:30:00'],
    ['listings:cleanup --source=all --limit=500', '08:00:00'],
    ['marches:importer', '06:30:00'],
]);

afterEach(function (): void {
    Date::setTestNow();
});

test('appels actifs, une tâche qui appelle l\'extérieur part à son heure', function (string $commande, string $heure): void {
    Date::setTestNow("2026-12-07 {$heure}");

    $evenements = planifie($commande);

    expect($evenements)->toHaveCount(1)
        ->and($evenements[0]->filtersPass(app()))->toBeTrue();
})->with('taches qui appellent l\'exterieur');

test('appels coupés, la même tâche ne part pas', function (string $commande, string $heure): void {
    Date::setTestNow("2026-12-07 {$heure}");
    config(['appels_externes.actifs' => false]);

    $evenements = planifie($commande);

    expect($evenements)->toHaveCount(1)
        ->and($evenements[0]->filtersPass(app()))->toBeFalse();
})->with('taches qui appellent l\'exterieur');
