<?php

namespace Tests\Support;

/**
 * Corpus de référence des tests NAF — partagé par le golden test et le test de parité PHP↔SQL.
 *
 * Deux tests qui ne classent pas le MÊME jeu de codes ne prouvent rien l'un de l'autre :
 * le corpus est donc construit ici, une fois.
 */
final class NafCorpus
{
    /**
     * Codes réels + synthétiques, dans les deux formats.
     *
     * ⚠️ Les sous-classes de `naf_libelles.php` ne suffisent PAS : 7 préfixes déclarés dans
     * `naf.familles` (12, 19, 35-39) n'y sont atteints par aucun code. Un code synthétique
     * par division les couvre.
     *
     * @return string[] codes dédupliqués, ordre déterministe
     */
    public static function codes(): array
    {
        $codes = [];

        foreach (array_keys(config('naf_libelles', [])) as $code) {
            $codes[] = $code;                 // 4711Z
            $codes[] = self::toDotted($code); // 47.11Z
        }

        foreach (array_keys(config('naf.divisions', [])) as $division) {
            $codes[] = $division . '00Z';
            $codes[] = self::toDotted($division . '00Z');
        }

        $codes = array_values(array_unique($codes));
        sort($codes, SORT_STRING);

        return $codes;
    }

    /**
     * Cas limites : ce sont eux qui cassent en premier lors d'une refonte.
     *
     * `null` est absent volontairement — les méthodes de NafService sont typées `string`.
     *
     * @return string[]
     */
    public static function edgeCases(): array
    {
        return [
            '',
            ' ',
            '  47.11Z  ',   // espaces autour
            '4711z',        // minuscule
            '47.11z',
            '47',           // division seule
            '471',          // 3 caractères
            '4',            // 1 caractère
            '0000Z',        // sentinelle présente dans les 3 tables
            '00.00Z',
            '9999Z',        // division inexistante
            '62.0.1Z',      // deux points (cas pathologique déjà couvert par normalize)
            'ABCDE',        // non numérique
        ];
    }

    /** Corpus complet : codes + cas limites. @return string[] */
    public static function all(): array
    {
        return array_merge(self::codes(), self::edgeCases());
    }

    /** "4711Z" → "47.11Z" (laisse intact tout ce qui fait 2 caractères ou moins). */
    public static function toDotted(string $code): string
    {
        return strlen($code) <= 2 ? $code : substr($code, 0, 2) . '.' . substr($code, 2);
    }
}
