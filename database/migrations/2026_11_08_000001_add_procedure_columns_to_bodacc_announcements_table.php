<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bodacc_announcements', function (Blueprint $table): void {
            $table->unsignedBigInteger('company_id')->nullable()->change();
            $table->char('siren', 9)->nullable()->index();
            $table->string('annonce_id', 20)->nullable()->index();
            $table->string('numero_annonce', 20)->nullable();
            $table->string('famille_avis', 20)->nullable()->index();
            $table->string('nature_jugement', 255)->nullable();
            $table->date('date_jugement')->nullable();
            $table->string('tribunal', 255)->nullable();
            $table->text('complement_jugement')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bodacc_announcements', function (Blueprint $table): void {
            $table->unsignedBigInteger('company_id')->nullable(false)->change();
            $table->dropIndex(['siren']);
            $table->dropIndex(['annonce_id']);
            $table->dropIndex(['famille_avis']);
            $table->dropColumn([
                'siren',
                'annonce_id',
                'numero_annonce',
                'famille_avis',
                'nature_jugement',
                'date_jugement',
                'tribunal',
                'complement_jugement',
            ]);
        });
    }
};
