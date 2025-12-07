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
        Schema::table('companies', function (Blueprint $table) {
            // Champs enrichis depuis Annuaire Entreprises
            $table->string('postal_code')->nullable()->after('address');
            $table->string('city')->nullable()->after('postal_code');
            $table->string('naf_code')->nullable()->after('ape_label');
            $table->string('legal_form')->nullable()->after('naf_code');
            $table->bigInteger('capital')->nullable()->after('legal_form');
            $table->integer('employees_count')->nullable()->after('effectifs');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn([
                'postal_code',
                'city',
                'naf_code',
                'legal_form',
                'capital',
                'employees_count',
            ]);
        });
    }
};
