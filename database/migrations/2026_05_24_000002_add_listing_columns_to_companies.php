<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('listing_source', 50)->nullable()->after('inpi_enriched_at');
            $table->text('listing_url')->nullable()->after('listing_source');
            $table->timestamp('listing_detected_at')->nullable()->after('listing_url');
            $table->unsignedBigInteger('listing_prix_demande')->nullable()->after('listing_detected_at');
            $table->string('listing_motif', 200)->nullable()->after('listing_prix_demande');

            $table->index('listing_detected_at', 'companies_listing_detected_idx');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropIndex('companies_listing_detected_idx');
            $table->dropColumn([
                'listing_source',
                'listing_url',
                'listing_detected_at',
                'listing_prix_demande',
                'listing_motif',
            ]);
        });
    }
};
