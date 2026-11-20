<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lie chaque événement à son annonce, d'où se lisent tribunal et numéro (ADR-012).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('procedure_timeline', function (Blueprint $table) {
            $table->foreignId('bodacc_announcement_id')->nullable()->constrained('bodacc_announcements')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('procedure_timeline', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bodacc_announcement_id');
        });
    }
};
