<?php

use App\Domaines\Commun\Tables\EchangeDeTables;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Un échange renomme des tables (DDL), ce qui valide implicitement la transaction de `RefreshDatabase` :
 * les tables d'essai sont créées et supprimées par chaque test.
 */
uses(DatabaseTruncation::class);

const TABLE_ESSAI = 'essai_echange';
const JUMELLE_ESSAI = 'essai_echange_chargement';

beforeEach(function (): void {
    $this->beforeApplicationDestroyed(fn () => $this->truncateTablesForAllConnections());

    foreach ([TABLE_ESSAI, JUMELLE_ESSAI, TABLE_ESSAI.'_ancien'] as $table) {
        Schema::dropIfExists($table);
    }

    foreach ([TABLE_ESSAI, JUMELLE_ESSAI] as $table) {
        Schema::create($table, function (Blueprint $colonnes): void {
            $colonnes->id();
            $colonnes->string('valeur');
        });
    }
});

afterEach(function (): void {
    foreach ([TABLE_ESSAI, JUMELLE_ESSAI, TABLE_ESSAI.'_ancien'] as $table) {
        Schema::dropIfExists($table);
    }
});

function valeursDeLaTable(string $table): array
{
    return DB::table($table)->pluck('valeur')->all();
}

test('la jumelle remplie devient la table et l\'ancienne table devient la jumelle', function (): void {
    DB::table(TABLE_ESSAI)->insert(['valeur' => 'ancienne']);
    DB::table(JUMELLE_ESSAI)->insert(['valeur' => 'nouvelle']);

    (new EchangeDeTables(TABLE_ESSAI, JUMELLE_ESSAI))->echanger();

    expect(valeursDeLaTable(TABLE_ESSAI))->toBe(['nouvelle'])
        ->and(valeursDeLaTable(JUMELLE_ESSAI))->toBe(['ancienne'])
        ->and(Schema::hasTable(TABLE_ESSAI.'_ancien'))->toBeFalse();
});

/*
 * Jumelle vide refusée et échange coupé repris : tests de la tâche du stock SIRENE, qui les mènent par
 * l'échange (`tests/Feature/Domaines/Identite/ReconstructionStockSireneTest.php`).
 */
test('sans échange coupé, la reprise ne touche rien', function (): void {
    DB::table(TABLE_ESSAI)->insert(['valeur' => 'ancienne']);

    (new EchangeDeTables(TABLE_ESSAI, JUMELLE_ESSAI))->reprendreEchange();

    expect(valeursDeLaTable(TABLE_ESSAI))->toBe(['ancienne'])
        ->and(valeursDeLaTable(JUMELLE_ESSAI))->toBe([]);
});
