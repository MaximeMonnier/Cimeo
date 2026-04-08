<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ajoute un index pour optimiser les requêtes sur company_id et source_type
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
