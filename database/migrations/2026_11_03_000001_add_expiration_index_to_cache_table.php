<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexe `cache.expiration` pour la purge quotidienne des entrées expirées
 * (`cache:purge-expired`, décision D1h #293, remesure RB4 de `database/audit/remesure-b1-prod.txt`).
 * Sans cet index, sélectionner les lignes expirées lit et verrouille toute la table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cache', function (Blueprint $table) {
            $table->index('expiration', 'cache_expiration_index');
        });
    }

    public function down(): void
    {
        Schema::table('cache', function (Blueprint $table) {
            $table->dropIndex('cache_expiration_index');
        });
    }
};
