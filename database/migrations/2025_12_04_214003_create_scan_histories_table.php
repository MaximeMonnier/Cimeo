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
        Schema::create('scan_histories', function (Blueprint $table) {
            $table->id();
            $table->integer('days_scanned'); // Nombre de jours scannés
            $table->integer('sirens_detected'); // Nombre de SIREN détectés
            $table->integer('companies_synced'); // Nombre d'entreprises synchronisées
            $table->integer('targets_identified'); // Nombre de cibles identifiées
            $table->integer('errors'); // Nombre d'erreurs
            $table->float('duration'); // Durée en secondes
            $table->enum('status', ['success', 'partial', 'failed'])->default('success');
            $table->text('error_message')->nullable(); // Message d'erreur si échec
            $table->timestamp('started_at'); // Date de début
            $table->timestamp('completed_at')->nullable(); // Date de fin
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scan_histories');
    }
};
