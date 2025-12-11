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
        Schema::table('financial_data', function (Blueprint $table) {
            $table->date('fiscal_year_end')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('financial_data', function (Blueprint $table) {
            $table->date('fiscal_year_end')->nullable(false)->change();
        });
    }
};
