<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->string('name')->nullable()->change();
            $table->string('naf_nomenclature', 12)->nullable();
            $table->char('diffusion', 1)->nullable();
            $table->date('fermee_le')->nullable();
            $table->char('code_commune', 5)->nullable();
            $table->string('departement', 3)->nullable()->index();
            $table->string('identite_source', 20)->nullable();
            $table->timestamp('identite_maj_le')->nullable();
        });
    }

    public function down(): void
    {
        // Requête sans modèle : une migration ne dépend pas d'un modèle qui change après elle ; sans
        // filtre `deleted_at`, les entreprises retirées comprises, que `NOT NULL` refuserait aussi.
        DB::table('companies')->whereNull('name')->update(['name' => '']);

        Schema::table('companies', function (Blueprint $table): void {
            $table->dropIndex(['departement']);
            $table->dropColumn([
                'naf_nomenclature',
                'diffusion',
                'fermee_le',
                'code_commune',
                'departement',
                'identite_source',
                'identite_maj_le',
            ]);
            $table->string('name')->nullable(false)->change();
        });
    }
};
