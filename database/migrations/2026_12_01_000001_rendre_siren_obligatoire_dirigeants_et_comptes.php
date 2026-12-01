<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dirigeants et comptes se gardent par SIREN (ADR-015, § Clés) : l'ancien code, qui écrivait sans
 * SIREN, est retiré (#536), `siren` devient obligatoire sur `company_officers` et `financial_data`,
 * et l'index unique `(company_id, fiscal_year_end)`, que ses `upsert()` lisaient, est retiré :
 * `financial_data` reste unique sur `(siren, fiscal_year_end)`. `company_id` garde son index simple,
 * que sa clé étrangère lit.
 */
return new class extends Migration
{
    private const TABLES = ['company_officers', 'financial_data'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            // Requête sans modèle : une migration ne dépend pas d'un modèle qui change après elle.
            $sansSiren = DB::table($table)->whereNull('siren')->count();

            if ($sansSiren > 0) {
                throw new RuntimeException("{$table} : {$sansSiren} ligne(s) sans SIREN ; mesure M6 de database/audit/mesures-lot7.sql, attendu 0 avant cette migration.");
            }
        }

        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->char('siren', 9)->nullable(false)->change();
            });
        }

        Schema::table('financial_data', function (Blueprint $blueprint): void {
            $blueprint->dropUnique(['company_id', 'fiscal_year_end']);
        });
    }

    public function down(): void
    {
        Schema::table('financial_data', function (Blueprint $blueprint): void {
            $blueprint->unique(['company_id', 'fiscal_year_end']);
        });

        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->char('siren', 9)->nullable()->change();
            });
        }
    }
};
