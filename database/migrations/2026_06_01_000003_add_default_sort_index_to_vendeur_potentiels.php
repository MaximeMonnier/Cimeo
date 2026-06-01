<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Index composite `(nb_signaux, siren)` sur `vendeur_potentiels` (OPT-V1).
 *
 * Le tri par défaut de la page Vendeurs est `ORDER BY nb_signaux DESC, siren DESC LIMIT 25`.
 * Sans index composite, MySQL 5.7 filesort les 169k lignes (~390 ms). Avec `(nb_signaux, siren)`,
 * il fait un backward index scan borné par le LIMIT → < 50 ms.
 *
 * `vendeur:rebuild-potentiels` reconstruit la table via `CREATE TABLE … LIKE` (qui copie tous les
 * index) puis swap atomique : cet index est donc préservé à chaque rebuild.
 */
return new class extends Migration
{
    private string $index = 'vendeur_potentiels_nbsig_siren_idx';

    public function up(): void
    {
        if (! Schema::hasTable('vendeur_potentiels') || $this->indexExists($this->index)) {
            return;
        }

        Schema::table('vendeur_potentiels', function ($table) {
            $table->index(['nb_signaux', 'siren'], $this->index);
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('vendeur_potentiels') && $this->indexExists($this->index)) {
            Schema::table('vendeur_potentiels', fn ($table) => $table->dropIndex($this->index));
        }
    }

    private function indexExists(string $name): bool
    {
        if (DB::getDriverName() !== 'mysql') {
            return collect(Schema::getIndexes('vendeur_potentiels'))
                ->contains('name', $name);
        }

        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', 'vendeur_potentiels')
            ->where('index_name', $name)
            ->exists();
    }
};
