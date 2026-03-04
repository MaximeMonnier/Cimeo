<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bodacc_scan_2025', function (Blueprint $table) {
            $table->id();
            $table->char('siren', 9)->index();
            $table->string('raison_sociale', 255)->nullable();
            $table->enum('type_annonce', ['cession_fonds', 'modification', 'radiation']);
            $table->string('sous_type', 100)->nullable();
            $table->date('date_publication')->index();
            $table->string('numero_annonce', 50)->nullable();
            $table->string('tribunal', 150)->nullable();
            $table->string('code_naf', 6)->nullable();
            $table->string('tranche_effectif', 10)->nullable();
            $table->string('adresse_siege', 500)->nullable();
            $table->char('code_postal', 5)->nullable();
            $table->string('forme_juridique', 100)->nullable();
            $table->date('date_creation_entreprise')->nullable();
            $table->json('bodacc_raw')->nullable();
            $table->json('sirene_raw')->nullable();
            $table->string('source', 50)->default('bodacc_2025');
            $table->timestamp('enriched_at')->nullable();
            $table->timestamps();

            $table->index('type_annonce');
            $table->unique(['siren', 'type_annonce', 'date_publication']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bodacc_scan_2025');
    }
};
