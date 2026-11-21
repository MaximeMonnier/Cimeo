<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `identite:geocoder-entreprises` ne sélectionne que les entreprises à `geocodage_adresse` vide,
 * parcourues par clé : sans index, chaque passage lirait toute la table (ADR-013).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->index('geocodage_adresse');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->dropIndex(['geocodage_adresse']);
        });
    }
};
