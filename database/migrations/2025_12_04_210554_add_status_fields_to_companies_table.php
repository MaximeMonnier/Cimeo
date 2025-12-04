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
            // Statut de santé de l'entreprise
            $table->enum('health_status', [
                'healthy',              // Entreprise saine
                'in_difficulty',        // En difficulté
                'collective_procedure', // Procédure collective
                'judicial_recovery',    // Redressement judiciaire
                'liquidation',         // Liquidation judiciaire
                'unknown'              // Statut inconnu
            ])->default('unknown')->after('status');

            // Date de la dernière procédure détectée
            $table->date('procedure_date')->nullable()->after('health_status');

            // Type de procédure (texte libre pour détails)
            $table->string('procedure_type')->nullable()->after('procedure_date');

            // Marquer si l'entreprise est une cible prioritaire
            $table->boolean('is_target')->default(false)->after('procedure_type');

            // Date de dernière synchronisation des données
            $table->timestamp('last_synced_at')->nullable()->after('is_target');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn([
                'health_status',
                'procedure_date',
                'procedure_type',
                'is_target',
                'last_synced_at'
            ]);
        });
    }
};
