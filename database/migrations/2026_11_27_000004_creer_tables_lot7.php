<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tables des domaines des dirigeants, des comptes et des effectifs (ADR-015). Chacune se garde par
 * SIREN ; `company_id`, quand elle en a un, est facultatif et passe à vide si l'entreprise est
 * purgée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rne_entreprises', function (Blueprint $table): void {
            $table->id();
            $table->char('siren', 9)->unique();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->bigInteger('capital')->nullable();
            $table->string('devise_capital', 10)->nullable();
            $table->boolean('opposition_prospection')->default(false);
            $table->string('rne_source', 20)->nullable();
            $table->timestamp('rne_maj_le')->nullable();
            $table->timestamp('rne_introuvable_le')->nullable();
            $table->timestamp('annuaire_essai_le')->nullable();
            $table->timestamps();
        });

        Schema::create('depots_comptes', function (Blueprint $table): void {
            $table->id();
            $table->string('annonce_id', 20)->unique();
            $table->char('siren', 9)->index();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->date('date_cloture')->nullable();
            $table->string('type_depot')->nullable();
            $table->string('confidentialite')->nullable();
            $table->date('date_parution')->nullable();
            $table->timestamps();
        });

        Schema::create('comptes_pdf', function (Blueprint $table): void {
            $table->id();
            $table->char('siren', 9)->index();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->string('bilan_id', 100)->unique();
            $table->date('date_cloture')->nullable();
            $table->enum('etat', ['a_lire', 'lu', 'refuse', 'supprime'])->default('a_lire')->index();
            $table->timestamps();
        });

        Schema::create('historique_tranches_effectif', function (Blueprint $table): void {
            $table->id();
            $table->char('siren', 9);
            $table->char('tranche_effectif', 2)->nullable();
            $table->unsignedSmallInteger('annee_effectif')->nullable();
            $table->string('source', 20);
            $table->timestamp('debut_le');
            $table->timestamp('fin_le')->nullable();

            $table->index(['siren', 'fin_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historique_tranches_effectif');
        Schema::dropIfExists('comptes_pdf');
        Schema::dropIfExists('depots_comptes');
        Schema::dropIfExists('rne_entreprises');
    }
};
