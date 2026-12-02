<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ventes', function (Blueprint $table): void {
            $table->id();
            $table->char('siren', 9)->index();
            $table->string('preuve', 10);
            $table->date('vendue_le');
            $table->string('reference');
            $table->timestamps();

            $table->unique(['siren', 'preuve', 'reference']);
            // L'écriture retrouve, par lot de sources, les ventes déjà écrites d'une preuve.
            $table->index(['preuve', 'reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ventes');
    }
};
