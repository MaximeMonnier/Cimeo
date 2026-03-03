<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('csv_imports', function (Blueprint $table) {
            $table->json('error_details')->nullable()->after('error_rows');
        });

        // Ajoute 'rolled_back' à l'enum status (MySQL 5.7)
        DB::statement("ALTER TABLE csv_imports MODIFY COLUMN status ENUM('pending','processing','done','failed','rolled_back') NOT NULL DEFAULT 'pending'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE csv_imports MODIFY COLUMN status ENUM('pending','processing','done','failed') NOT NULL DEFAULT 'pending'");

        Schema::table('csv_imports', function (Blueprint $table) {
            $table->dropColumn('error_details');
        });
    }
};
