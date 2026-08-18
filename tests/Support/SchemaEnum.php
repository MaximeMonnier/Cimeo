<?php

namespace Tests\Support;

use RuntimeException;

/**
 * Valeurs d'une colonne ENUM, lues dans les migrations.
 *
 * C'est le schéma qui arbitre : MySQL tourne en mode strict, toute autre valeur est refusée
 * (`1265 Data truncated`). Recopier ces listes dans un test les ferait diverger comme le reste.
 */
final class SchemaEnum
{
    /**
     * Dernière déclaration ENUM de la colonne, forme Blueprint ou SQL brut.
     *
     * @return list<string>
     */
    public static function values(string $table, string $colonne): array
    {
        $fichiers = glob(base_path('database/migrations/*.php'));
        sort($fichiers);

        $valeurs = null;
        $t       = preg_quote($table, '/');
        $c       = preg_quote($colonne, '/');

        foreach ($fichiers as $fichier) {
            $code = file_get_contents($fichier);

            // Seul `up()` fait foi : le `down()` d'une migration de changement d'enum reporte
            // l'ANCIENNE liste, et c'est elle qu'on lirait en parcourant le fichier entier.
            if (preg_match('/function up\(\).*?(?=function down\(\)|$)/s', $code, $m)) {
                $code = $m[0];
            }

            if (preg_match_all('/Schema::(?:create|table)\(\s*[\'"]' . $t . '[\'"].*?\n\s*\}\);/s', $code, $blocs)) {
                foreach ($blocs[0] as $bloc) {
                    if (preg_match('/->enum\(\s*[\'"]' . $c . '[\'"]\s*,\s*\[(.*?)\]/s', $bloc, $m)) {
                        $valeurs = self::litteraux($m[1]);
                    }
                }
            }

            if (preg_match('/ALTER TABLE\s+`?' . $t . '`?.*?MODIFY COLUMN\s+`?' . $c . '`?\s+ENUM\s*\((.*?)\)/is', $code, $m)) {
                $valeurs = self::litteraux($m[1]);
            }
        }

        if ($valeurs === null) {
            throw new RuntimeException(
                "Aucune déclaration ENUM trouvée pour {$table}.{$colonne} — la source de vérité a bougé, "
                . 'les tests qui en dépendent ne gardent plus rien.'
            );
        }

        return $valeurs;
    }

    /** @return list<string> */
    private static function litteraux(string $corps): array
    {
        preg_match_all('/[\'"]([^\'"]+)[\'"]/', $corps, $m);

        return array_values(array_unique($m[1]));
    }
}
