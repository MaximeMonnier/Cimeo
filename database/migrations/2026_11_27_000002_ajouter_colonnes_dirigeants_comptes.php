<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Colonnes de provenance et de reconnaissance des dirigeants et des comptes (ADR-015) : groupe
 * `dirigeants` et clés d'un mandat sur `company_officers` ; groupes `compte_resultat` et `bilan`, et
 * compléments `pdf` des quatre colonnes que lit la lecture des PDF, sur `financial_data`.
 */
return new class extends Migration
{
    /** Colonnes de `financial_data` que le PDF d'une cible complète (ADR-011, « Source et date »). */
    private const COMPLEMENTS_PDF = ['revenue', 'profit', 'total_assets', 'equity'];

    public function up(): void
    {
        Schema::table('company_officers', function (Blueprint $table): void {
            $table->string('role_code', 10)->nullable()->after('role');
            $table->string('personne_cle')->nullable()->after('name');
            $table->string('dirigeants_source', 30)->nullable();
            $table->timestamp('dirigeants_maj_le')->nullable();
        });

        Schema::table('financial_data', function (Blueprint $table): void {
            $table->string('compte_resultat_source', 20)->nullable();
            $table->timestamp('compte_resultat_maj_le')->nullable();
            $table->string('bilan_source', 20)->nullable();
            $table->timestamp('bilan_maj_le')->nullable();

            foreach (self::COMPLEMENTS_PDF as $colonne) {
                $table->string("{$colonne}_source", 20)->nullable();
                $table->timestamp("{$colonne}_maj_le")->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('company_officers', function (Blueprint $table): void {
            $table->dropColumn(['role_code', 'personne_cle', 'dirigeants_source', 'dirigeants_maj_le']);
        });

        Schema::table('financial_data', function (Blueprint $table): void {
            $table->dropColumn([
                'compte_resultat_source',
                'compte_resultat_maj_le',
                'bilan_source',
                'bilan_maj_le',
                ...array_map(fn (string $colonne): string => "{$colonne}_source", self::COMPLEMENTS_PDF),
                ...array_map(fn (string $colonne): string => "{$colonne}_maj_le", self::COMPLEMENTS_PDF),
            ]);
        });
    }
};
