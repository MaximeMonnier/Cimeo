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
        Schema::table('bodacc_scan', function (Blueprint $table) {
            // Requis pour la requête "nouvelles cessions des 7 derniers jours"
            // dans StatsController::buildVueEnsembleData() — sans cet index : full scan 556k lignes (~540ms)
            $table->index('created_at', 'bodacc_scan_created_at_idx');
        });
    }

    public function down(): void
    {
        Schema::table('bodacc_scan', function (Blueprint $table) {
            $table->dropIndex('bodacc_scan_created_at_idx');
        });
    }
};
