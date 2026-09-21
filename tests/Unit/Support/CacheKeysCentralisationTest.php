<?php

namespace Tests\Unit\Support;

use Tests\TestCase;

/**
 * Aucune clé de cache ne se déclare hors de `CacheKeys`.
 *
 * Motif : une clé écrite par un repository et purgée par une commande de warm a divergé
 * pendant des mois (`vendeur.analyse.v1` contre `v4` en lecture). Un `Cache::forget`
 * désaligné ne lève rien — il cesse simplement de purger, comme un cron vert qui ne scanne
 * plus rien. Ce test est le seul mécanisme qui le signale.
 */
class CacheKeysCentralisationTest extends TestCase
{
    /** Connecteurs : leurs constantes portent un token OAuth, pas une donnée de page. */
    private const EXEMPTS = [
        'app/Http/Integrations/Dila/DilaConnector.php',
        'app/Http/Integrations/Inpi/InpiConnector.php',
    ];

    public function test_aucune_cle_de_cache_en_litteral_hors_de_cache_keys(): void
    {
        $fautifs = [];

        foreach ($this->fichiersPhpDeApp() as $fichier) {
            foreach (file($fichier) as $numero => $ligne) {
                // Premier argument de Cache::remember/forget/put/get/has : un littéral de
                // chaîne signifie que la clé est déclarée ici plutôt que dans CacheKeys.
                if (preg_match('/Cache::(remember|forget|put|get|has|pull|add)\s*\(\s*[\'"]/', $ligne)) {
                    $fautifs[] = $this->cheminRelatif($fichier) . ':' . ($numero + 1) . ' — ' . trim($ligne);
                }
            }
        }

        $this->assertSame([], $fautifs, sprintf(
            "%d clé(s) de cache déclarée(s) hors de App\\Support\\CacheKeys :\n%s",
            count($fautifs),
            implode("\n", $fautifs)
        ));
    }

    /** @return list<string> */
    private function fichiersPhpDeApp(): array
    {
        $exempts = array_map(fn ($c) => base_path($c), self::EXEMPTS);
        $fichiers = [];

        $iterateur = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(base_path('app'), \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterateur as $fichier) {
            $chemin = $fichier->getPathname();
            if (str_ends_with($chemin, '.php')
                && $chemin !== base_path('app/Support/CacheKeys.php')
                && ! in_array($chemin, $exempts, true)) {
                $fichiers[] = $chemin;
            }
        }

        sort($fichiers);

        return $fichiers;
    }

    private function cheminRelatif(string $chemin): string
    {
        return ltrim(str_replace(base_path(), '', $chemin), '/');
    }
}
