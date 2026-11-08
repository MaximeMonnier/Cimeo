<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bilan d'un passage (ADR-011, surveillance) : lignes traitées, lignes en échec, premier message
 * d'erreur. Vides sur les passages écrits par `App\Listeners\RecordCronRun`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cron_runs', function (Blueprint $table) {
            $table->unsignedInteger('traites')->nullable();
            $table->unsignedInteger('echecs')->nullable();
            $table->text('erreur')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cron_runs', function (Blueprint $table) {
            $table->dropColumn(['traites', 'echecs', 'erreur']);
        });
    }
};
