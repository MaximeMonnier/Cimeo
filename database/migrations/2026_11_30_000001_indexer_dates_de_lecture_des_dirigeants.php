<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `dirigeants:completer-registre` filtre chaque nuit les mandats et les fiches du RNE changés depuis
 * son dernier passage (`dirigeants_maj_le`, `rne_maj_le`) : sans index, chaque passage lit les deux
 * tables en entier (ADR-015).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_officers', function (Blueprint $table): void {
            $table->index('dirigeants_maj_le', 'company_officers_dirigeants_maj_le_index');
        });

        Schema::table('rne_entreprises', function (Blueprint $table): void {
            $table->index('rne_maj_le', 'rne_entreprises_rne_maj_le_index');
        });
    }

    public function down(): void
    {
        Schema::table('rne_entreprises', function (Blueprint $table): void {
            $table->dropIndex('rne_entreprises_rne_maj_le_index');
        });

        Schema::table('company_officers', function (Blueprint $table): void {
            $table->dropIndex('company_officers_dirigeants_maj_le_index');
        });
    }
};
