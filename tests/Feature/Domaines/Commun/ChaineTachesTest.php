<?php

use App\Models\CronRun;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\Taches\CommandeDeChaineSansTacheEssai;
use Tests\Support\Taches\TacheDeChaineEssai;
use Tests\Support\Taches\TacheQuiLeveEssai;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    TacheDeChaineEssai::$lancees = [];
});

/**
 * @param  list<string>  $apres
 */
function tacheDeChaine(string $signature, array $apres = [], ?string $echec = null, ?string $chaine = 'essai', int $traites = 1, bool $bloquante = true): TacheDeChaineEssai
{
    $tache = new TacheDeChaineEssai($signature, $apres, $echec, $chaine, $traites, $bloquante);

    app(Kernel::class)->registerCommand($tache);

    return $tache;
}

function lancerChaine(string $chaine = 'essai'): int
{
    return Artisan::call('taches:enchainer', ['chaine' => $chaine]);
}

/**
 * @return array<string, string>
 */
function statutsJournalises(): array
{
    return CronRun::query()->orderBy('id')->pluck('status', 'command')->all();
}

test('trois tâches sont lancées dans l\'ordre de leurs dépendances', function (): void {
    tacheDeChaine('essai:a', ['essai:b']);
    tacheDeChaine('essai:c');
    tacheDeChaine('essai:b', ['essai:c']);

    expect(lancerChaine())->toBe(0)
        ->and(TacheDeChaineEssai::$lancees)->toBe(['essai:c', 'essai:b', 'essai:a'])
        ->and(statutsJournalises())->toBe(['essai:c' => 'success', 'essai:b' => 'success', 'essai:a' => 'success']);
});

test('à égalité, les tâches passent par nom croissant', function (): void {
    tacheDeChaine('essai:c');
    tacheDeChaine('essai:a');
    tacheDeChaine('essai:d', ['essai:b']);
    tacheDeChaine('essai:b');

    lancerChaine();

    expect(TacheDeChaineEssai::$lancees)->toBe(['essai:a', 'essai:b', 'essai:c', 'essai:d']);
});

test('une tâche dont la dépendance a échoué sans rien traiter n\'est pas lancée', function (): void {
    tacheDeChaine('essai:source', echec: 'panne', traites: 0);
    tacheDeChaine('essai:suite', ['essai:source']);

    expect(lancerChaine())->toBe(1)
        ->and(TacheDeChaineEssai::$lancees)->toBe(['essai:source']);

    $ligne = CronRun::query()->where('command', 'essai:suite')->sole();

    expect($ligne->status)->toBe('ignored')
        ->and($ligne->erreur)->toBe('non lancée : essai:source en échec')
        ->and($ligne->runtime_ms)->toBeNull()
        ->and($ligne->traites)->toBeNull()
        ->and($ligne->echecs)->toBeNull();
});

test('une seule dépendance en échec suffit à ne pas lancer, et le motif ne nomme que les dépendances en échec', function (): void {
    tacheDeChaine('essai:a', echec: 'panne', traites: 0);
    tacheDeChaine('essai:b');
    tacheDeChaine('essai:c', echec: 'panne', traites: 0);
    tacheDeChaine('essai:d', ['essai:a', 'essai:b']);
    tacheDeChaine('essai:e', ['essai:a', 'essai:b', 'essai:c']);

    expect(lancerChaine())->toBe(1)
        ->and(TacheDeChaineEssai::$lancees)->toBe(['essai:a', 'essai:b', 'essai:c'])
        ->and(CronRun::query()->where('command', 'essai:d')->sole()->erreur)->toBe('non lancée : essai:a en échec')
        ->and(CronRun::query()->where('command', 'essai:e')->sole()->erreur)->toBe('non lancée : essai:a, essai:c en échec');
});

test('une tâche non lancée empêche aussi celles qui l\'attendent', function (): void {
    tacheDeChaine('essai:a', echec: 'panne', traites: 0);
    tacheDeChaine('essai:b', ['essai:a']);
    tacheDeChaine('essai:c', ['essai:b']);

    expect(lancerChaine())->toBe(1)
        ->and(TacheDeChaineEssai::$lancees)->toBe(['essai:a'])
        ->and(CronRun::query()->where('command', 'essai:c')->sole()->erreur)->toBe('non lancée : essai:b en échec');
});

test('une dépendance en échec qui a traité des lignes laisse passer la suite, et reste en échec au journal', function (): void {
    tacheDeChaine('essai:source', echec: 'refus sur une ligne', traites: 3);
    tacheDeChaine('essai:suite', ['essai:source']);

    expect(lancerChaine())->toBe(1)
        ->and(TacheDeChaineEssai::$lancees)->toBe(['essai:source', 'essai:suite'])
        ->and(statutsJournalises())->toBe(['essai:source' => 'failed', 'essai:suite' => 'success']);

    $ligne = CronRun::query()->where('command', 'essai:source')->sole();

    expect($ligne->traites)->toBe(3)
        ->and($ligne->echecs)->toBe(1)
        ->and($ligne->erreur)->toBe('refus sur une ligne');
});

test('une dépendance déclarée non bloquante laisse passer la suite, même sans rien traiter', function (): void {
    tacheDeChaine('essai:source', echec: 'panne', traites: 0, bloquante: false);
    tacheDeChaine('essai:suite', ['essai:source']);

    expect(lancerChaine())->toBe(1)
        ->and(TacheDeChaineEssai::$lancees)->toBe(['essai:source', 'essai:suite'])
        ->and(statutsJournalises())->toBe(['essai:source' => 'failed', 'essai:suite' => 'success']);
});

test('une dépendance arrêtée avant son exécution empêche la suite, même déclarée non bloquante', function (): void {
    tacheDeChaine('essai:exige {obligatoire}', bloquante: false);
    tacheDeChaine('essai:suite', ['essai:exige']);

    expect(lancerChaine())->toBe(1)
        ->and(TacheDeChaineEssai::$lancees)->toBe([])
        ->and(statutsJournalises())->toBe(['essai:exige' => 'failed', 'essai:suite' => 'ignored']);
});

test('une tâche sans lien avec un échec est lancée quand même', function (): void {
    tacheDeChaine('essai:a', echec: 'panne');
    tacheDeChaine('essai:b');

    expect(lancerChaine())->toBe(1)
        ->and(TacheDeChaineEssai::$lancees)->toBe(['essai:a', 'essai:b'])
        ->and(statutsJournalises())->toBe(['essai:a' => 'failed', 'essai:b' => 'success']);
});

test('un cycle est refusé sans lancement ni journal, et seules ses tâches sont nommées', function (): void {
    tacheDeChaine('essai:a', ['essai:b']);
    tacheDeChaine('essai:b', ['essai:a']);
    tacheDeChaine('essai:aval', ['essai:a']);
    tacheDeChaine('essai:libre');

    expect(lancerChaine())->toBe(1)
        ->and(TacheDeChaineEssai::$lancees)->toBe([])
        ->and(CronRun::query()->count())->toBe(0);

    $sortie = Artisan::output();

    expect($sortie)->toContain('essai:a, essai:b')
        ->and($sortie)->not->toContain('essai:aval')
        ->and($sortie)->not->toContain('essai:libre');
});

test('une tâche qui s\'attend elle-même est un cycle', function (): void {
    tacheDeChaine('essai:a', ['essai:a']);

    expect(lancerChaine())->toBe(1)
        ->and(TacheDeChaineEssai::$lancees)->toBe([])
        ->and(Artisan::output())->toContain('essai:a');
});

test('une dépendance hors de la chaîne est refusée sans lancement ni journal', function (): void {
    tacheDeChaine('essai:a');
    tacheDeChaine('essai:b', ['essai:absente']);
    tacheDeChaine('essai:c', ['autre:d']);
    tacheDeChaine('autre:d', chaine: 'autre');

    expect(lancerChaine())->toBe(1)
        ->and(TacheDeChaineEssai::$lancees)->toBe([])
        ->and(CronRun::query()->count())->toBe(0);

    expect(Artisan::output())->toContain('essai:b attend essai:absente')
        ->toContain('essai:c attend autre:d');
});

test('chaque tâche a sa ligne de journal, avec durée, compteurs et première erreur', function (): void {
    tacheDeChaine('essai:a', traites: 4);
    tacheDeChaine('essai:b', echec: 'première cause', traites: 3);

    lancerChaine();

    $lignes = CronRun::query()->orderBy('id')->get();

    expect($lignes)->toHaveCount(2)
        ->and($lignes[0]->status)->toBe('success')
        ->and($lignes[0]->runtime_ms)->toBeInt()
        ->and($lignes[0]->traites)->toBe(4)
        ->and($lignes[0]->echecs)->toBe(0)
        ->and($lignes[0]->erreur)->toBeNull()
        ->and($lignes[0]->ran_at)->not->toBeNull()
        ->and($lignes[1]->status)->toBe('failed')
        ->and($lignes[1]->runtime_ms)->toBeInt()
        ->and($lignes[1]->traites)->toBe(3)
        ->and($lignes[1]->echecs)->toBe(1)
        ->and($lignes[1]->erreur)->toBe('première cause');
});

test('la première erreur journalisée est coupée à 2000 caractères', function (): void {
    tacheDeChaine('essai:a', echec: str_repeat('é', 2500));

    lancerChaine();

    expect(CronRun::query()->sole()->erreur)->toBe(str_repeat('é', 2000));
});

test('le journal porte le nom de la commande, sans argument', function (): void {
    tacheDeChaine('essai:a {departement?} {--annee=2026}');

    lancerChaine();

    expect(CronRun::query()->sole()->command)->toBe('essai:a');
});

test('le code de sortie vaut 0 quand toutes les tâches réussissent, 1 sinon', function (): void {
    tacheDeChaine('essai:a');
    tacheDeChaine('essai:b', ['essai:a']);

    expect(lancerChaine())->toBe(0);

    tacheDeChaine('essai:c', echec: 'panne');

    expect(lancerChaine())->toBe(1);
});

test('une chaîne sans tâche l\'affiche et rend 0', function (): void {
    tacheDeChaine('essai:a');

    expect(lancerChaine('vide'))->toBe(0)
        ->and(trim(Artisan::output()))->toBe('Aucune tâche dans la chaîne vide.')
        ->and(TacheDeChaineEssai::$lancees)->toBe([])
        ->and(CronRun::query()->count())->toBe(0);
});

test('une commande de la chaîne qui n\'étend pas Tache n\'est jamais lancée', function (): void {
    $commande = new CommandeDeChaineSansTacheEssai;
    app(Kernel::class)->registerCommand($commande);
    tacheDeChaine('essai:a');

    expect(lancerChaine())->toBe(0)
        ->and($commande->lancee)->toBeFalse()
        ->and(array_keys(statutsJournalises()))->toBe(['essai:a']);
});

test('une tâche hors de toute chaîne n\'est pas lancée', function (): void {
    app(Kernel::class)->registerCommand(new TacheQuiLeveEssai);
    tacheDeChaine('essai:a');

    expect(lancerChaine())->toBe(0)
        ->and(array_keys(statutsJournalises()))->toBe(['essai:a']);
});

test('une entrée refusée avant l\'exécution donne une ligne en échec, et la chaîne continue', function (): void {
    tacheDeChaine('essai:exige {obligatoire}');
    tacheDeChaine('essai:suivante');

    expect(lancerChaine())->toBe(1)
        ->and(TacheDeChaineEssai::$lancees)->toBe(['essai:suivante']);

    $ligne = CronRun::query()->where('command', 'essai:exige')->sole();

    expect($ligne->status)->toBe('failed')
        ->and($ligne->erreur)->toContain('obligatoire')
        ->and($ligne->runtime_ms)->toBeInt()
        ->and($ligne->traites)->toBeNull()
        ->and($ligne->echecs)->toBeNull()
        ->and(CronRun::query()->where('command', 'essai:suivante')->sole()->status)->toBe('success');
});

test('taches:enchainer est connue d\'Artisan', function (): void {
    expect(Artisan::all())->toHaveKey('taches:enchainer');
});
