<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->string('scores_source', 20)->nullable();
            $table->timestamp('scores_maj_le')->nullable();
        });

        Schema::table('vendeur_potentiels', function (Blueprint $table): void {
            $table->boolean('fragile')->default(false);
            $table->date('a_vendu_le')->nullable();
            $table->string('base_valorisation', 20)->nullable();
            $table->char('empreinte', 32)->nullable();
        });

        Schema::table('opportunity_scores', function (Blueprint $table): void {
            $table->char('empreinte', 32)->nullable();
        });

        Schema::table('company_valuations', function (Blueprint $table): void {
            $table->char('siren', 9)->nullable()->after('company_id');
            $table->string('base', 20)->nullable();
            $table->char('empreinte', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('company_valuations', function (Blueprint $table): void {
            $table->dropColumn(['siren', 'base', 'empreinte']);
        });

        Schema::table('opportunity_scores', function (Blueprint $table): void {
            $table->dropColumn('empreinte');
        });

        Schema::table('vendeur_potentiels', function (Blueprint $table): void {
            $table->dropColumn(['fragile', 'a_vendu_le', 'base_valorisation', 'empreinte']);
        });

        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn(['scores_source', 'scores_maj_le']);
        });
    }
};
