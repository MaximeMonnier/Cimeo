<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Supprime les tables de l'ancien lecteur du BODACC, sans écrivain depuis le lot 4 : décisions de
 * #347 et #623 (ADR-017), dernier compte de prod dans
 * `database/audit/suppression-tables-ancien-lecteur-prod.txt`.
 */
return new class extends Migration
{
    public function up(): void
    {
        // `bodacc_sync_queue` porte la clé étrangère vers `scan_histories` : elle part la première.
        Schema::dropIfExists('bodacc_sync_queue');
        Schema::dropIfExists('scan_histories');
        Schema::dropIfExists('bodacc_scan_jobs');
    }

    /**
     * Recrée les trois tables vides, au schéma de `2025_12_04_214003_create_scan_histories_table`,
     * `2026_03_03_100004_create_bodacc_scan_jobs_table` et `2026_04_07_000001_create_bodacc_sync_queue_table`.
     */
    public function down(): void
    {
        Schema::create('scan_histories', function (Blueprint $table) {
            $table->id();
            $table->integer('days_scanned');
            $table->integer('sirens_detected');
            $table->integer('companies_synced');
            $table->integer('targets_identified');
            $table->integer('errors');
            $table->float('duration');
            $table->enum('status', ['success', 'partial', 'failed'])->default('success');
            $table->text('error_message')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('bodacc_scan_jobs', function (Blueprint $table) {
            $table->id();
            $table->integer('scan_year');
            $table->string('type_annonce', 50);
            $table->enum('status', ['pending', 'running', 'done', 'failed'])->default('pending');
            $table->integer('last_page_processed')->default(0);
            $table->integer('total_records_found')->nullable();
            $table->integer('total_pages')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index(['scan_year', 'type_annonce']);
        });

        Schema::create('bodacc_sync_queue', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('scan_history_id');
            $table->string('siren', 9);
            $table->string('keyword', 100)->nullable();
            $table->enum('status', ['pending', 'processed', 'failed'])->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['scan_history_id', 'siren']);
            $table->index(['scan_history_id', 'status']);

            $table->foreign('scan_history_id')
                ->references('id')
                ->on('scan_histories')
                ->onDelete('cascade');
        });
    }
};
