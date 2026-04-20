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
            $table->string('date_naissance_dirigeant', 10)->nullable()->after('fonction_dirigeant');
        });
    }

    public function down(): void
    {
        Schema::table('bodacc_scan', function (Blueprint $table) {
            $table->dropColumn('date_naissance_dirigeant');
        });
    }
};
