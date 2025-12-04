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
        Schema::table('bodacc_announcements', function (Blueprint $table) {
            // Type d'avis BODACC (from API)
            $table->string('announcement_type')->nullable()->after('title');

            // Journal de publication
            $table->string('journal')->nullable()->after('announcement_type');

            // Indication si c'est une procédure collective
            $table->boolean('is_collective_procedure')->default(false)->after('journal');

            // Catégorie simplifiée
            $table->enum('category', [
                'liquidation',
                'judicial_recovery',
                'safeguard',
                'other'
            ])->nullable()->after('is_collective_procedure');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bodacc_announcements', function (Blueprint $table) {
            $table->dropColumn([
                'announcement_type',
                'journal',
                'is_collective_procedure',
                'category'
            ]);
        });
    }
};
