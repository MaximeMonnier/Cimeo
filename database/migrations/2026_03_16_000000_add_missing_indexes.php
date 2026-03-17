<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('opportunity_scores', function (Blueprint $table) {
            $table->index('confidence');
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->index(['created_at', 'is_target']);
        });
    }

    public function down(): void
    {
        Schema::table('opportunity_scores', function (Blueprint $table) {
            $table->dropIndex(['confidence']);
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->dropIndex(['created_at', 'is_target']);
        });
    }
};
