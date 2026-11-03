<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Supprime cinq colonnes jamais remplies en prod (fiches d'`audit-base.md`, remesure RB2 de
 * `database/audit/remesure-b1-prod.txt`, décision D1h #293) : `procedure_type`,
 * `related_officer_id` et `source_url` de `procedure_timeline`, et `source_url` de
 * `difficulty_reasons` et de `company_officers`.
 *
 * Chaque `source_url` de `difficulty_reasons` et `company_officers` part par un `Schema::table`
 * seul, sans autre changement : MySQL 8.4 la supprime alors en place (INSTANT), sans reconstruire
 * la table (volume de `company_officers` en prod : sa fiche d'`audit-base.md`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('procedure_timeline', function (Blueprint $table) {
            $table->dropForeign('procedure_timeline_related_officer_id_foreign');
        });

        Schema::table('procedure_timeline', function (Blueprint $table) {
            $table->dropColumn(['procedure_type', 'related_officer_id', 'source_url']);
        });

        Schema::table('difficulty_reasons', function (Blueprint $table) {
            $table->dropColumn('source_url');
        });

        Schema::table('company_officers', function (Blueprint $table) {
            $table->dropColumn('source_url');
        });
    }

    /**
     * Recrée les colonnes vides au type et à la place de leurs migrations de création
     * (`2025_12_07_120001`, `120002` et `120003`), avec la clé étrangère vers `company_officers`.
     */
    public function down(): void
    {
        Schema::table('company_officers', function (Blueprint $table) {
            $table->text('source_url')->nullable()->after('source');
        });

        Schema::table('difficulty_reasons', function (Blueprint $table) {
            $table->text('source_url')->nullable()->after('source_type');
        });

        Schema::table('procedure_timeline', function (Blueprint $table) {
            $table->enum('procedure_type', ['sauvegarde', 'redressement', 'liquidation'])->nullable()->after('company_id');
            $table->foreignId('related_officer_id')->nullable()->after('details')->constrained('company_officers')->nullOnDelete();
            $table->text('source_url')->nullable()->after('source');
        });
    }
};
