<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendeur_scores', function (Blueprint $table) {
            $table->id();
            $table->string('siren', 9)->unique();
            $table->unsignedTinyInteger('score');
            $table->enum('level', ['tres_probable', 'probable', 'possible', 'faible']);
            $table->enum('confidence', ['high', 'medium', 'low']);
            $table->json('details');
            $table->text('recommendation');
            $table->timestamp('calculated_at');
            $table->timestamps();

            $table->index('score');
            $table->index('level');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendeur_scores');
    }
};
