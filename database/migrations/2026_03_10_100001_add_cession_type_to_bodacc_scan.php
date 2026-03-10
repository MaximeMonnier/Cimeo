<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ajoute la colonne cession_type à bodacc_scan.
 *
 * Permet de distinguer les cessions judiciaires (plan de cession suite à procédure collective)
 * des cessions amiables (transaction entre parties sans intervention judiciaire).
 * Valeur par défaut 'unknown' — mise à jour par la commande `php artisan cessions:classify`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bodacc_scan', function (Blueprint $table) {
            $table->enum('cession_type', ['amiable', 'judiciaire', 'unknown'])
                ->default('unknown')
                ->after('type_annonce')
                ->index();
        });
    }

    public function down(): void
    {
        Schema::table('bodacc_scan', function (Blueprint $table) {
            $table->dropIndex(['cession_type']);
            $table->dropColumn('cession_type');
        });
    }
};
