<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Une annonce de procédure, une ligne (ADR-012) : les reprises du lot 4 ont fondu les doublons
 * d'`external_id` (`database/audit/reprise-procedures-prod-apres.txt`, mesure P2).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bodacc_announcements', function (Blueprint $table): void {
            $table->unique('external_id', 'bodacc_announcements_external_id_unique');
            $table->dropIndex('bodacc_announcements_external_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('bodacc_announcements', function (Blueprint $table): void {
            $table->index('external_id', 'bodacc_announcements_external_id_index');
            $table->dropUnique('bodacc_announcements_external_id_unique');
        });
    }
};
