<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * `companies.last_synced_at` n'était écrite que par l'ancienne synchronisation des vendeurs, avec la date d'insertion et
 * non celle d'une synchronisation (R27) ; elle sort avec elle (#577). La date de l'identité est `identite_maj_le`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn('last_synced_at');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->timestamp('last_synced_at')->nullable()->after('is_target');
        });
    }
};
