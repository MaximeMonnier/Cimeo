<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ajoute les raisons `operational_failure` et `fraud`, que l'écriture refusait en mode strict (R4).
 */
return new class extends Migration
{
    private const RAISONS = [
        'insolvency',
        'liquidity_crisis',
        'market_loss',
        'competition',
        'mismanagement',
        'debt_burden',
        'structural',
        'external_shock',
        'other',
    ];

    public function up(): void
    {
        Schema::table('difficulty_reasons', function (Blueprint $table) {
            $table->enum('reason', [...self::RAISONS, 'operational_failure', 'fraud'])->change();
        });
    }

    public function down(): void
    {
        Schema::table('difficulty_reasons', function (Blueprint $table) {
            $table->enum('reason', self::RAISONS)->change();
        });
    }
};
