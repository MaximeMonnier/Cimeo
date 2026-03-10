<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            // 'bodacc' = détectée automatiquement (comportement existant)
            // 'manual' = ajoutée via le moteur de recherche du Dashboard
            $table->enum('source', ['bodacc', 'manual'])->default('bodacc')->after('is_target');
            $table->index('source');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropIndex(['source']);
            $table->dropColumn('source');
        });
    }
};
