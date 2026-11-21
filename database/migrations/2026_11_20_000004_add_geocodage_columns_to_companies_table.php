<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->string('geocodage_source', 20)->nullable();
            $table->timestamp('geocodage_maj_le')->nullable();
            $table->timestamp('geocodage_echec_le')->nullable();
            $table->char('geocodage_adresse', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn([
                'geocodage_source',
                'geocodage_maj_le',
                'geocodage_echec_le',
                'geocodage_adresse',
            ]);
        });
    }
};
