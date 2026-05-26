<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ma_news', function (Blueprint $table) {
            $table->string('secteur', 100)->nullable()->after('ville');
            $table->boolean('is_pme')->nullable()->after('secteur');
            $table->string('pays_acheteur', 50)->nullable()->after('is_pme');
        });
    }

    public function down(): void
    {
        Schema::table('ma_news', function (Blueprint $table) {
            $table->dropColumn(['secteur', 'is_pme', 'pays_acheteur']);
        });
    }
};
