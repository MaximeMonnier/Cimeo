<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('difficulty_reasons', function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::table('procedure_timeline', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('difficulty_reasons', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        Schema::table('procedure_timeline', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
