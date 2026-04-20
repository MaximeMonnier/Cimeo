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
            // tinyint unsigned (max 255) → smallint unsigned (max 65 535)
            // Nécessaire pour les grandes entreprises (ex: Carrefour = 1 470 établissements)
            $table->smallInteger('nb_etablissements')->unsigned()->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->tinyInteger('nb_etablissements')->unsigned()->nullable()->change();
        });
    }
};
