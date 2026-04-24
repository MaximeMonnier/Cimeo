<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bodacc_scan', function (Blueprint $table) {
            $table->unsignedBigInteger('prix_cession')->nullable()->after('cession_type');
            $table->char('siren_acheteur', 9)->nullable()->after('prix_cession');
            $table->string('nom_acheteur', 255)->nullable()->after('siren_acheteur');
            $table->index('prix_cession', 'bodacc_scan_prix_idx');
            $table->index('siren_acheteur', 'bodacc_scan_siren_acheteur_idx');
        });
    }

    public function down(): void
    {
        Schema::table('bodacc_scan', function (Blueprint $table) {
            $table->dropIndex('bodacc_scan_prix_idx');
            $table->dropIndex('bodacc_scan_siren_acheteur_idx');
            $table->dropColumn(['prix_cession', 'siren_acheteur', 'nom_acheteur']);
        });
    }
};
