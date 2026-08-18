<?php

use App\Services\NafService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Format canonique POINTÉ ("47.11Z") pour tous les codes NAF stockés.
 *
 * Le format était mixte : 5,3 M de codes pointés contre ~28 k non pointés, ces derniers produits
 * par `bodacc:fix-naf` (qui supprimait le point) et propagés vers `companies` par le `MAX()` de
 * `bodacc:sync-vendeurs` — `'4711Z' > '47.11Z'` lexicographiquement. Les deux sont corrigés dans
 * le même commit, sans quoi l'invariant se réérode chaque nuit.
 *
 * ⚠️ `sirene_entreprises` (4,3 M lignes) est DÉJÀ 100 % pointée : cette migration ne fait que
 *    l'asserter. C'est ce qui rend la direction « pointé » ~175× moins coûteuse que l'inverse.
 */
return new class extends Migration
{
    /** table => colonne. `sirene_entreprises` est vérifiée, pas réécrite. */
    private const CIBLES = [
        'companies'          => 'naf_code',
        'bodacc_scan'        => 'code_naf',
        'vendeur_potentiels' => 'code_naf',
    ];

    private const BACKUP = 'naf_format_migration_backup';

    private const CHUNK = 20000;

    public function up(): void
    {
        $naf = app(NafService::class);

        // Le backup des ids touchés est ce qui rend le down() EXACT : sans lui, on ne saurait pas
        // quelles lignes étaient non pointées avant.
        //
        // ⚠️ Créée SI ABSENTE, jamais recréée. Après une interruption à mi-parcours, la relance
        //    doit CONSERVER les ids déjà relevés : les lignes correspondantes ayant été réécrites,
        //    un nouveau relevé ne les verrait plus et le `down()` cesserait de les restaurer.
        if (! Schema::hasTable(self::BACKUP)) {
            Schema::create(self::BACKUP, function (Blueprint $table) {
                $table->string('table_name', 32);
                $table->unsignedBigInteger('row_id');
                $table->primary(['table_name', 'row_id']);
            });
        }

        foreach (self::CIBLES as $table => $colonne) {
            // INSERT IGNORE : la PK (table_name, row_id) rejette les ids déjà relevés par une
            // exécution précédente, ce qui rend la migration rejouable après une interruption.
            DB::statement(sprintf(
                'INSERT IGNORE INTO %s (table_name, row_id) SELECT %s, id FROM %s WHERE %s',
                self::BACKUP,
                DB::getPdo()->quote($table),
                $table,
                $this->conditionNonCanonique($colonne)
            ));

            $ids = DB::table(self::BACKUP)->where('table_name', $table)->pluck('row_id');

            foreach ($ids->chunk(self::CHUNK) as $lot) {
                DB::table($table)
                    ->whereIn('id', $lot->all())
                    ->update([$colonne => DB::raw($naf->buildNormalizeSQL($colonne))]);
            }
        }

        $this->assertSireneDejaCanonique();

        // `code_naf` n'avait aucun index alors que le filtre NAF fait un LIKE dessus.
        // Garde de présence : sans elle, une relance après interruption échoue sur « Duplicate key ».
        $dejaIndexe = collect(DB::select('SHOW INDEX FROM vendeur_potentiels'))
            ->contains(fn ($i) => $i->Key_name === 'vendeur_potentiels_code_naf_idx');

        if (! $dejaIndexe) {
            Schema::table('vendeur_potentiels', function (Blueprint $table) {
                $table->index('code_naf', 'vendeur_potentiels_code_naf_idx');
            });
        }
    }

    public function down(): void
    {
        foreach (self::CIBLES as $table => $colonne) {
            $ids = DB::table(self::BACKUP)->where('table_name', $table)->pluck('row_id');

            foreach ($ids->chunk(self::CHUNK) as $lot) {
                DB::table($table)
                    ->whereIn('id', $lot->all())
                    ->update([$colonne => DB::raw("REPLACE({$colonne}, '.', '')")]);
            }
        }

        Schema::table('vendeur_potentiels', function (Blueprint $table) {
            $table->dropIndex('vendeur_potentiels_code_naf_idx');
        });

        Schema::dropIfExists(self::BACKUP);
    }

    /**
     * Lignes à réécrire : ni nulles, ni vides, ni déjà pointées, et de longueur 3 à 5 — au-delà
     * ce n'est pas un code NAF et le pointer déborderait du varchar(6) de `bodacc_scan`.
     *
     * ⚠️ Le marqueur « inconnu » 0000Z est traité comme les autres : la base le contenait déjà
     *    à 94 % sous forme pointée (00.00Z), l'exempter aurait figé les deux formes.
     */
    private function conditionNonCanonique(string $colonne): string
    {
        return "{$colonne} IS NOT NULL
            AND {$colonne} <> ''
            AND {$colonne} NOT LIKE '%.%'
            AND CHAR_LENGTH({$colonne}) BETWEEN 3 AND 5
            AND {$colonne} REGEXP '^[0-9]{2}'";
    }

    /** Échoue bruyamment plutôt que de laisser croire que l'invariant tient. */
    private function assertSireneDejaCanonique(): void
    {
        $restantes = DB::table('sirene_entreprises')
            ->whereRaw($this->conditionNonCanonique('code_naf'))
            ->count();

        if ($restantes > 0) {
            throw new RuntimeException(
                "sirene_entreprises : {$restantes} codes NAF non pointés alors que la table est "
                . "censée être 100 % canonique. Vérifier ImportSireneUnitesLegalesCommand avant de rejouer."
            );
        }
    }
};
