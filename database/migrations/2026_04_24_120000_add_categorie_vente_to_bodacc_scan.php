<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bodacc_scan', function (Blueprint $table) {
            $table->string('categorie_vente', 150)->nullable()->after('cession_type');
            $table->index('categorie_vente', 'bodacc_scan_categorie_vente_idx');
        });
    }

    public function down(): void
    {
        Schema::table('bodacc_scan', function (Blueprint $table) {
            $table->dropIndex('bodacc_scan_categorie_vente_idx');
            $table->dropColumn('categorie_vente');
        });
    }
};
