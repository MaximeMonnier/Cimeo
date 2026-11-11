<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bodacc_scan', function (Blueprint $table): void {
            $table->string('annonce_id', 20)->nullable()->index('bodacc_scan_annonce_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('bodacc_scan', function (Blueprint $table): void {
            $table->dropIndex('bodacc_scan_annonce_id_index');
            $table->dropColumn('annonce_id');
        });
    }
};
