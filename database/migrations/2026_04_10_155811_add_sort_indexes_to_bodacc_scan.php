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
            // Requis pour ORDER BY raison_sociale sur la page Entreprises (Module Cessions)
            // Sans index : filesort de 157k lignes → ~6s. Avec index : ~50ms.
            $table->index(['scan_year', 'raison_sociale'], 'bodacc_scan_year_raison_idx');
        });
    }

    public function down(): void
    {
        Schema::table('bodacc_scan', function (Blueprint $table) {
            $table->dropIndex('bodacc_scan_year_raison_idx');
        });
    }
};
