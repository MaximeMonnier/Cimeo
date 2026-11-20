<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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
        // Liste écrite en entier : `Tests\Support\SchemaEnum` lit les valeurs dans ce texte.
        Schema::table('difficulty_reasons', function (Blueprint $table) {
            $table->enum('reason', [
                'insolvency',
                'liquidity_crisis',
                'market_loss',
                'competition',
                'mismanagement',
                'debt_burden',
                'structural',
                'external_shock',
                'other',
                'operational_failure',
                'fraud',
            ])->change();
        });
    }

    public function down(): void
    {
        // Sans modèle : une migration ne dépend pas d'un code qui évolue après elle, et les lignes
        // à la corbeille comptent aussi. Une valeur retirée serait refusée par la colonne.
        DB::table('difficulty_reasons')
            ->whereIn('reason', ['operational_failure', 'fraud'])
            ->update(['reason' => 'other']);

        Schema::table('difficulty_reasons', function (Blueprint $table) {
            $table->enum('reason', self::RAISONS)->change();
        });
    }
};
