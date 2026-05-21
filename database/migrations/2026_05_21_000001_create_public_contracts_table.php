<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('public_contracts', function (Blueprint $table) {
            $table->id();
            $table->string('siren', 9)->index();
            $table->string('uid', 100)->nullable()->unique();
            $table->decimal('montant', 15, 2)->nullable();
            $table->unsignedSmallInteger('duree_mois')->nullable();
            $table->date('date_notification')->nullable()->index();
            $table->date('date_fin_estimee')->nullable()->index();
            $table->text('objet')->nullable();
            $table->string('acheteur_siret', 14)->nullable();
            $table->unsignedSmallInteger('modification_id')->default(0);
            $table->timestamps();

            // Lookup ValuationCalculator : contrats actifs d'un SIREN
            $table->index(['siren', 'date_fin_estimee', 'modification_id'], 'pc_siren_fin_modif_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('public_contracts');
    }
};
