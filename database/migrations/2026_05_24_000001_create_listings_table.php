<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listings', function (Blueprint $table) {
            $table->id();
            $table->string('source', 50);                      // 'transentreprise', 'jal', 'greffe'
            $table->string('external_id', 100)->nullable();    // ID côté source (ex: PAC264802A)
            $table->text('url')->nullable();
            $table->string('titre', 500)->nullable();
            $table->string('secteur_raw', 200)->nullable();    // tel que publié, pas NAF
            $table->string('commune', 100)->nullable();
            $table->char('departement', 3)->nullable();
            $table->string('region', 100)->nullable();
            $table->unsignedBigInteger('ca_min')->nullable();
            $table->unsignedBigInteger('ca_max')->nullable();
            $table->unsignedBigInteger('prix_demande')->nullable();    // null si confidentiel
            $table->string('motif_cession', 200)->nullable();          // 'retraite', 'nouveau projet'...
            $table->date('date_publication')->nullable();
            $table->char('siren', 9)->nullable();
            $table->unsignedTinyInteger('siren_confidence')->nullable(); // 0-100
            $table->timestamp('siren_resolved_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('scraped_at')->useCurrent();
            $table->timestamps();

            $table->unique(['source', 'external_id'], 'uq_listings_source_external');
            $table->index('siren', 'listings_siren_idx');
            $table->index(['departement', 'date_publication'], 'listings_dept_date_idx');
            $table->index(['is_active', 'date_publication'], 'listings_active_date_idx');
            $table->index('source', 'listings_source_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listings');
    }
};
