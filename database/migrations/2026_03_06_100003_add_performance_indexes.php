<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->index('is_target');
            $table->index('health_status');
            $table->index(['is_target', 'health_status']);
            $table->index('naf_code');
            $table->index('postal_code');
        });

        Schema::table('opportunity_scores', function (Blueprint $table) {
            // score et level sont déjà indexés dans la migration de création
            // On ajoute uniquement le composite pour les JOIN + ORDER BY
            $table->index(['company_id', 'score']);
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropIndex(['is_target']);
            $table->dropIndex(['health_status']);
            $table->dropIndex(['is_target', 'health_status']);
            $table->dropIndex(['naf_code']);
            $table->dropIndex(['postal_code']);
        });

        Schema::table('opportunity_scores', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'score']);
        });
    }
};
