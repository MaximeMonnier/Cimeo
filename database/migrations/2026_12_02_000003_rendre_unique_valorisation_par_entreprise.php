<?php

use App\Models\Company;
use App\Models\CompanyValuation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Une valorisation par entreprise (R51, ADR-016) : `siren` rempli depuis `companies` puis unique,
 * `company_id` unique et facultatif ; `calculated_at` perd son `ON UPDATE CURRENT_TIMESTAMP` (R42),
 * sur cette table et sur `opportunity_scores`.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Eloquent n'exprime pas un HAVING sur COUNT(*) sans expression brute.
        $doublons = CompanyValuation::query()->select('company_id')->groupBy('company_id')->having(DB::raw('COUNT(*)'), '>', 1)->count();

        if ($doublons > 0) {
            throw new RuntimeException("company_valuations : {$doublons} entreprise(s) à plusieurs valorisations, l'index unique ne peut pas se poser.");
        }

        // Une seule requête, sans toucher `updated_at` (`toBase()`) : le SIREN de l'entreprise, supprimées comprises.
        CompanyValuation::query()->toBase()->update([
            'siren' => Company::withTrashed()->select('siren')->whereColumn('companies.id', 'company_valuations.company_id')->toBase(),
        ]);

        // L'index unique se pose avant que l'index simple parte : la clé étrangère garde un index.
        Schema::table('company_valuations', function (Blueprint $table): void {
            $table->unique('company_id');
            $table->unique('siren');
        });

        Schema::table('company_valuations', function (Blueprint $table): void {
            $table->dropIndex('company_valuations_company_id_index');
            $table->unsignedBigInteger('company_id')->nullable()->change();
            $table->timestamp('calculated_at')->useCurrent()->comment('Date du calcul')->change();
        });

        Schema::table('opportunity_scores', function (Blueprint $table): void {
            $table->timestamp('calculated_at')->useCurrent()->change();
        });
    }

    public function down(): void
    {
        Schema::table('opportunity_scores', function (Blueprint $table): void {
            $table->timestamp('calculated_at')->useCurrent()->useCurrentOnUpdate()->change();
        });

        CompanyValuation::query()->whereNull('company_id')->delete();

        Schema::table('company_valuations', function (Blueprint $table): void {
            $table->index('company_id');
        });

        Schema::table('company_valuations', function (Blueprint $table): void {
            $table->dropUnique(['company_id']);
            $table->dropUnique(['siren']);
            $table->unsignedBigInteger('company_id')->nullable(false)->change();
            $table->timestamp('calculated_at')->useCurrent()->useCurrentOnUpdate()->comment('Date du calcul')->change();
        });
    }
};
