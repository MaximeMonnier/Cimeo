<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dirigeants et comptes se gardent par SIREN (ADR-015) : `siren` est rempli sur les lignes
 * existantes, `company_id` devient facultatif et la purge d'une entreprise retirée ne les emporte
 * plus (`nullOnDelete()`). `siren` reste facultatif jusqu'au retrait de l'ancien code (#536), dont
 * les écrivains l'ignorent. L'index unique `(company_id, fiscal_year_end)` reste : l'ancien code
 * s'y appuie encore pour ses `upsert()`.
 */
return new class extends Migration
{
    private const TABLES = ['company_officers', 'financial_data'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->char('siren', 9)->nullable()->after('company_id');
            });

            // Requête sans modèle : une migration ne dépend pas d'un modèle qui change après elle.
            // Le SIREN de l'entreprise, retirée comprise (la sous-requête ne filtre pas
            // `deleted_at`), est recopié en une requête ; `companies.siren` est unique, retirées
            // comprises. Seul un SIREN de neuf caractères est recopié : un SIREN vide (ligne sans
            // identité) ne rattacherait rien, et un plus long ferait échouer l'`UPDATE` vers le
            // `char(9)` en mode strict, la table restant à moitié migrée. `LIKE` à neuf `_` (un
            // caractère chacun) dit la longueur sans fonction propre à un moteur.
            DB::table($table)->update([
                'siren' => DB::table('companies')
                    ->select('companies.siren')
                    ->whereColumn('companies.id', "{$table}.company_id")
                    ->where('companies.siren', 'like', str_repeat('_', 9)),
            ]);

            Schema::table($table, function (Blueprint $blueprint) use ($table): void {
                $blueprint->dropForeign(['company_id']);
                $blueprint->unsignedBigInteger('company_id')->nullable()->change();
                $blueprint->foreign('company_id')->references('id')->on('companies')->nullOnDelete();

                if ($table === 'financial_data') {
                    $blueprint->unique(['siren', 'fiscal_year_end']);
                } else {
                    $blueprint->index('siren');
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            // Les lignes sans entreprise sont celles qu'une purge a gardées par SIREN : avec la
            // cascade rendue, la purge les aurait emportées, et `company_id` ne peut plus être vide.
            DB::table($table)->whereNull('company_id')->delete();

            Schema::table($table, function (Blueprint $blueprint) use ($table): void {
                $blueprint->dropForeign(['company_id']);

                if ($table === 'financial_data') {
                    $blueprint->dropUnique(['siren', 'fiscal_year_end']);
                } else {
                    $blueprint->dropIndex(['siren']);
                }
            });

            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->unsignedBigInteger('company_id')->nullable(false)->change();
                $blueprint->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
                $blueprint->dropColumn('siren');
            });
        }
    }
};
