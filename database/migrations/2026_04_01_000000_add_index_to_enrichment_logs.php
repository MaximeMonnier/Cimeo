<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Vérifie que l'index n'existe pas déjà avant de le créer
        Schema::table('enrichment_logs', function (Blueprint $table) {
            $table->index(['company_id', 'source_type'], 'idx_enrichment_company_source');
        });
    }

    public function down(): void
    {
        Schema::table('enrichment_logs', function (Blueprint $table) {
            $table->dropIndex('idx_enrichment_company_source');
        });
    }
};
