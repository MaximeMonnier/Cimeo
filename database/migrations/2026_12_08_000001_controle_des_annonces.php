<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Date du dernier contrôle d'une annonce (ADR-017, R71) : `annonces:controler` prend les annonces
 * actives les moins récemment contrôlées, jamais contrôlées d'abord, `id` en départage. L'index suit
 * cet ordre ; InnoDB y ajoute la clé primaire.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            $table->timestamp('controle_le')->nullable()->after('geocoded_at');
            $table->index(['is_active', 'controle_le'], 'listings_active_controle_idx');
        });
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            $table->dropIndex('listings_active_controle_idx');
            $table->dropColumn('controle_le');
        });
    }
};
