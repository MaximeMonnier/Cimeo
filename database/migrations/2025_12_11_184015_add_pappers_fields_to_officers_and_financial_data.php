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
        // Ajouter des champs à company_officers pour les données Pappers
        Schema::table('company_officers', function (Blueprint $table) {
            $table->string('nationality')->nullable()->after('type');
            $table->date('birth_date')->nullable()->after('nationality');
            $table->text('address')->nullable()->after('birth_date');
            $table->boolean('is_active')->default(true)->after('address');
        });

        // Ajouter des champs à financial_data pour les données Pappers
        Schema::table('financial_data', function (Blueprint $table) {
            $table->integer('fiscal_year')->nullable()->after('company_id');
            $table->bigInteger('gross_result')->nullable()->after('gross_profit');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('company_officers', function (Blueprint $table) {
            $table->dropColumn(['nationality', 'birth_date', 'address', 'is_active']);
        });

        Schema::table('financial_data', function (Blueprint $table) {
            $table->dropColumn(['fiscal_year', 'gross_result']);
        });
    }
};
