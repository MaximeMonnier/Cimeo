<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * `companies.source` n'acceptait que 'bodacc' et 'manual', alors que `bodacc:sync-vendeurs` y écrit
 * 'bodacc_sync' et 'bodacc_sync_cession'. Via `INSERT IGNORE`, MySQL range la VALEUR D'ERREUR `''`,
 * que toute comparaison à un littéral hors énumération matche : `source='xxxxx'` rendait les mêmes
 * 182 267 lignes que `source='bodacc_sync_cession'`. Cf. CLAUDE.md §8.5.
 *
 * Les deux valeurs sont AJOUTÉES EN FIN : les index internes de 'bodacc' et 'manual' ne bougent pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE `companies` MODIFY COLUMN `source` ENUM(
            'bodacc',
            'manual',
            'bodacc_sync',
            'bodacc_sync_cession'
        ) NOT NULL DEFAULT 'bodacc'");

        // Les lignes à `''` sont la passe VENDEUR : mesuré le 20/08/2026, 100 % d'entre elles
        // portent une annonce `type_annonce='modification'` (10 690 seulement une cession), et la
        // passe cession n'a jamais tourné. Il n'y a donc rien à départager ici.
        DB::statement("UPDATE `companies` SET `source` = 'bodacc_sync' WHERE `source` = ''");
    }

    public function down(): void
    {
        // Restaure la valeur d'erreur `''` d'avant la migration. Elle n'est écrivable qu'en mode
        // non strict — sans cette parenthèse, l'UPDATE lèverait et l'ALTER suivant tronquerait
        // les deux valeurs en silence, ce que cette migration corrige justement.
        $sqlMode = DB::selectOne('SELECT @@SESSION.sql_mode AS mode')->mode;
        DB::statement("SET SESSION sql_mode = ''");

        try {
            DB::table('companies')
                ->whereIn('source', ['bodacc_sync', 'bodacc_sync_cession'])
                ->update(['source' => '']);
        } finally {
            DB::statement('SET SESSION sql_mode = ' . DB::getPdo()->quote($sqlMode));
        }

        DB::statement("ALTER TABLE `companies` MODIFY COLUMN `source` ENUM(
            'bodacc',
            'manual'
        ) NOT NULL DEFAULT 'bodacc'");
    }
};
