<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Personnes que nomme une annonce de procédure : administrateur, mandataire, liquidateur,
 * commissaire à l'exécution du plan (ADR-012).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contacts_judiciaires', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('bodacc_announcement_id')->constrained('bodacc_announcements')->cascadeOnDelete();
            $table->string('role', 30);
            $table->string('nom', 255);
            $table->text('designation');
            $table->date('date');
            $table->timestamps();

            $table->index(['company_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contacts_judiciaires');
    }
};
