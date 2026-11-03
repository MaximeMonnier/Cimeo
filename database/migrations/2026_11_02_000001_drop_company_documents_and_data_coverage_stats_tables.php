<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Supprime deux tables vides depuis leur création, jamais écrites (fiches `company_documents` et
 * `data_coverage_stats` d'`audit-base.md`, verdict « supprimer » de la synthèse D1h, #293) ;
 * remesurées à 0 ligne en prod (RB1, `database/audit/remesure-b1-prod.txt`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('company_documents');
        Schema::dropIfExists('data_coverage_stats');
    }

    /**
     * Recrée les deux tables vides, au schéma de leurs migrations de création
     * (`2025_12_07_120004_create_company_documents_table`,
     * `2025_12_07_120007_create_data_coverage_stats_table`).
     */
    public function down(): void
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
                'other',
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

        Schema::create('data_coverage_stats', function (Blueprint $table) {
            $table->id();

            // Total général
            $table->integer('total_companies')->default(0);

            // Couverture par source
            $table->integer('pappers_count')->default(0);
            $table->integer('infogreffe_count')->default(0);
            $table->integer('legifrance_count')->default(0);
            $table->integer('boamp_count')->default(0);
            $table->integer('annuaire_count')->default(0);

            // Couverture par type de données
            $table->integer('with_financials')->default(0);
            $table->integer('with_officers')->default(0);
            $table->integer('with_difficulties')->default(0);
            $table->integer('with_timeline')->default(0);
            $table->integer('with_valuation')->default(0);

            // Pourcentages calculés (pour faciliter l'affichage)
            $table->decimal('financial_coverage', 5, 2)->default(0.00);
            $table->decimal('officer_coverage', 5, 2)->default(0.00);
            $table->decimal('difficulty_coverage', 5, 2)->default(0.00);
            $table->decimal('timeline_coverage', 5, 2)->default(0.00);
            $table->decimal('valuation_coverage', 5, 2)->default(0.00);
            $table->decimal('overall_coverage', 5, 2)->default(0.00); // Moyenne générale

            // Métadonnées
            $table->timestamp('calculated_at')->useCurrent();
            $table->timestamp('created_at')->useCurrent();

            // Index pour performances
            $table->index('calculated_at');
        });
    }
};
