<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rcs_changes_2025', function (Blueprint $table) {
            $table->id();
            $table->char('siren', 9);
            $table->string('raison_sociale', 255)->nullable();
            $table->string('type_changement', 100);
            $table->string('ancien_dirigeant', 255)->nullable();
            $table->string('nouveau_dirigeant', 255)->nullable();
            $table->date('date_changement')->index();
            $table->date('date_depot_greffe')->nullable();
            $table->string('greffe', 100)->nullable();
            $table->json('raw_data')->nullable();
            $table->foreignId('import_batch_id')->constrained('csv_imports');
            $table->timestamps();

            $table->index('siren');
            $table->unique(['siren', 'date_changement', 'type_changement']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rcs_changes_2025');
    }
};
