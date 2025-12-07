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
        Schema::create('company_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');

            // Type de document
            $table->enum('document_type', [
                'financial_statement', // Bilan comptable
                'judgment',           // Jugement de tribunal
                'notice',             // Avis BOAMP
                'act',                // Acte RCS
                'other'
            ]);

            // Informations du document
            $table->string('title');
            $table->text('description')->nullable();
            $table->date('document_date')->nullable(); // Date du document

            // Stockage
            $table->text('url')->nullable(); // URL du document en ligne
            $table->string('file_path')->nullable(); // Chemin si téléchargé localement

            // Métadonnées
            $table->string('source')->nullable(); // pappers, infogreffe, legifrance, boamp

            $table->timestamps();

            // Index pour performances
            $table->index('company_id');
            $table->index('document_type');
            $table->index('document_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('company_documents');
    }
};
