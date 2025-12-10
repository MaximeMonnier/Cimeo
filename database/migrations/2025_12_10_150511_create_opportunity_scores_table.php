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
        Schema::create('opportunity_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->integer('score'); // 0-100
            $table->string('level'); // excellent, good, medium, low
            $table->string('confidence'); // high, medium, low
            $table->json('criteria_details'); // Détails de chaque critère
            $table->text('recommendation'); // Recommandation textuelle
            $table->timestamp('calculated_at');
            $table->timestamps();

            $table->unique('company_id');
            $table->index('score');
            $table->index('level');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('opportunity_scores');
    }
};
