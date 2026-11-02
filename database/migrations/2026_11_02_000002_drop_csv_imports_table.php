<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Supprime `csv_imports`, vide en prod et sans écrivain depuis le retrait de l'import CSV
 * (fiche `csv_imports` d'`audit-base.md`, décision D1h #293). Jouée après la suppression de
 * `rcs_changes_2025`, dont la clé étrangère la visait.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('csv_imports');
    }

    /**
     * Recrée la table vide, au schéma de `2026_03_03_100001_create_csv_imports_table` complété
     * par `2026_03_03_100005_update_csv_imports_add_error_details` (colonne `error_details`,
     * valeur `rolled_back` de l'ENUM `status`).
     */
    public function down(): void
    {
        Schema::create('csv_imports', function (Blueprint $table) {
            $table->id();
            $table->string('filename', 255);
            $table->string('source', 100);
            $table->enum('status', ['pending', 'processing', 'done', 'failed', 'rolled_back'])->default('pending');
            $table->integer('total_rows')->default(0);
            $table->integer('processed_rows')->default(0);
            $table->integer('skipped_rows')->default(0);
            $table->integer('error_rows')->default(0);
            $table->json('error_details')->nullable();
            $table->timestamp('imported_at')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('source');
        });
    }
};
