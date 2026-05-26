<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ma_news', function (Blueprint $table) {
            $table->id();

            // Source RSS
            $table->string('source', 50);               // 'lesechos', 'latribune', 'bfmbusiness', 'usinenouvelle', 'challenges'
            $table->string('external_id', 255);         // md5(url) — clé de déduplication
            $table->text('url');
            $table->string('titre', 500);
            $table->text('resume')->nullable();          // description RSS (titre + résumé, pas l'article complet)
            $table->date('date_publication');

            // Extraction Claude
            $table->string('type_operation', 50)->nullable();   // 'acquisition'|'fusion'|'cession'|'rachat'|'prise_participation'
            $table->unsignedBigInteger('montant_euros')->nullable();
            $table->string('acheteur', 200)->nullable();
            $table->string('cible', 200)->nullable();           // nom de l'entreprise cible
            $table->string('ville', 100)->nullable();
            $table->boolean('is_relevant')->default(false);     // true si article M&A réel (pas du bruit)
            $table->text('entreprises_raw')->nullable();        // JSON — noms bruts extraits par Claude

            // Résolution SIREN (sur la cible)
            $table->char('siren', 9)->nullable();
            $table->unsignedTinyInteger('siren_confidence')->nullable(); // 0-100
            $table->timestamp('siren_resolved_at')->nullable();

            // Méta
            $table->boolean('claude_processed')->default(false);
            $table->timestamp('fetched_at')->useCurrent();
            $table->timestamps();

            $table->unique(['source', 'external_id'], 'uq_ma_news_source_ext');
            $table->index('date_publication');
            $table->index(['is_relevant', 'date_publication']);
            $table->index('siren');
            $table->index('source');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ma_news');
    }
};
