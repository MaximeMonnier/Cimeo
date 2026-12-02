<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vente préparée par le tribunal dans la procédure en cours (ADR-012, § État de procédure) :
 * fin du maintien de l'activité autorisé et date limite de dépôt des offres, groupe `procedure`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->date('procedure_maintien_jusqu_au')->nullable();
            $table->date('procedure_offres_avant_le')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn(['procedure_maintien_jusqu_au', 'procedure_offres_avant_le']);
        });
    }
};
