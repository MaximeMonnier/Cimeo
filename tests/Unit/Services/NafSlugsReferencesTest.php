<?php

namespace Tests\Unit\Services;

use Tests\TestCase;

/**
 * Aucun slug de famille écrit en dur ne doit désigner une famille inexistante.
 *
 * ⚠️ Ce test existe parce que le cas s'est produit SIX fois dans un seul fichier
 * (`SecteurCessionCriterion`) sans que rien ne le signale. Un slug supprimé qui traîne dans un
 * `in_array()` strict ne lève aucune erreur : la branche meurt en silence, et le score de
 * dizaines de milliers d'entreprises change sans que personne ne le voie.
 *
 * ⚠️ Deux contrôles EXACTS plutôt qu'une heuristique large. Une première version cherchait tout
 * littéral en `snake_case` près du mot « famille » : **271 faux positifs** (`ca_min`, `is_pme`,
 * `familleavis_lib`…). Un test bruyant finit désactivé — donc précision plutôt que couverture.
 */
class NafSlugsReferencesTest extends TestCase
{
    private const RACINES = ['app', 'resources/js'];

    /**
     * Les migrations figent un état passé : leurs slugs DOIVENT rester ceux du jour où elles ont
     * tourné, même supprimés depuis. Le service, lui, porte la mécanique d'expansion et cite donc
     * légitimement les anciens slugs.
     */
    private const EXCLUS = ['database/migrations', 'app/Services/NafService.php'];

    /**
     * Contrôle 1 — le plus important : après un éclatement, plus rien ne doit désigner le slug
     * disparu. C'est exactement ce qui a cassé `SecteurCessionCriterion` au split de
     * `restauration_chr`.
     *
     * @test
     */
    public function test_aucun_code_ne_reference_un_slug_disparu(): void
    {
        $disparus = array_keys(config('naf.familles_historiques', []));

        if ($disparus === []) {
            $this->markTestSkipped('Aucune famille éclatée à ce jour — rien à vérifier.');
        }

        $fautifs = [];

        foreach ($this->fichiers() as $chemin) {
            $contenu = file_get_contents($chemin);

            foreach ($disparus as $slug) {
                if (! preg_match_all("/['\"]" . preg_quote($slug, '/') . "['\"]/", $contenu, $m, PREG_OFFSET_CAPTURE)) {
                    continue;
                }

                foreach ($m[0] as [, $offset]) {
                    $ligne     = substr_count(substr($contenu, 0, $offset), "\n") + 1;
                    $fautifs[] = sprintf('%s:%d → %s', $this->relatif($chemin), $ligne, $slug);
                }
            }
        }

        $this->assertSame([], $fautifs, sprintf(
            "%d référence(s) à un slug de famille DISPARU :\n  %s\n\n"
            . "Ces familles ont été éclatées. Remplacer par les familles issues du split — "
            . "une comparaison stricte sur un slug disparu ne lève rien.",
            count($fautifs),
            implode("\n  ", $fautifs)
        ));
    }

    /**
     * Contrôle 2 — tout TABLEAU de familles ne contient que des slugs réels, quelle que soit sa forme.
     *
     * Cible le motif qui a produit le bug : une liste de familles en dur, comparée par
     * `in_array(..., true)`, dont un élément ne désigne plus rien.
     *
     * ⚠️ La détection ne s'ancre sur AUCUNE syntaxe. Elle a longtemps exigé `const X = […];`,
     *    si bien qu'une `private array $secteurs`, une variable locale ou un argument inline
     *    passaient au travers — ADR-007 annonçait « quel que soit son nom », ce qui n'était vrai
     *    que des CONSTANTES. Tout littéral `[...]` est désormais examiné.
     *
     * ⚠️ C'est le seuil de MAJORITÉ, pas l'ancrage syntaxique, qui tient les faux positifs à
     *    distance — vérifié en élargissant : 5 326 blocs balayés, 2 retenus, 0 faux positif.
     *    Sans ce seuil, une heuristique large avait produit 271 faux positifs (`ca_min`,
     *    `is_pme`…), et un test bruyant finit désactivé.
     *
     * ⚠️ Il ne voit que ce qui EXISTE. Une famille jamais citée ne peut pas lui apparaître :
     *    l'oubli se garde ailleurs, par l'exhaustivité vérifiée dans `CriteresVocabulaireTest`.
     *
     * @test
     */
    public function test_les_listes_de_familles_ne_citent_que_des_slugs_reels(): void
    {
        $connus  = array_keys(config('naf.familles', []));
        $fautifs = [];

        foreach ($this->fichiers() as $chemin) {
            $contenu = file_get_contents($chemin);

            // ⚠️ Commentaires ET heredoc/nowdoc retirés AVANT d'extraire. Les commentaires, parce
            //    qu'une apostrophe française (« est déjà ») se lit sinon comme un littéral. Les heredoc,
            //    parce que le prompt JSON d'`ExtractMaEntitiesRequest` cite des secteurs entre crochets :
            //    c'est le seul faux positif que le balayage élargi pourrait produire.
            $code = preg_replace('~//[^\n]*|/\*.*?\*/|<<<[\'"]?(\w+)[\'"]?.*?\n\s*\1~s', '', $contenu);

            if (! preg_match_all('/\[(.*?)\]/s', $code, $blocs, PREG_OFFSET_CAPTURE)) {
                continue;
            }

            foreach ($blocs[1] as $i => [$corps, $offsetBloc]) {
                preg_match_all("/['\"]([^'\"]+)['\"]/", $corps, $valeurs);
                $valeurs = $valeurs[1];

                if ($valeurs === []) {
                    continue;
                }

                $reels    = array_values(array_intersect($valeurs, $connus));
                $inconnus = array_values(array_diff($valeurs, $connus));

                // Seuil : c'est une liste de familles si la majorité de ses valeurs en sont.
                // C'est LUI le rempart contre les faux positifs, pas l'ancrage syntaxique.
                if (count($reels) <= count($valeurs) / 2) {
                    continue;
                }

                foreach ($inconnus as $valeur) {
                    $ligne     = substr_count(substr($code, 0, $blocs[0][$i][1]), "\n") + 1;
                    $fautifs[] = sprintf('%s:~%d → %s', $this->relatif($chemin), $ligne, $valeur);
                }
            }
        }

        $this->assertSame([], $fautifs, sprintf(
            "%d valeur(s) inconnue(s) dans une liste de familles :\n  %s\n\n"
            . "Ces branches sont MORTES — `in_array(..., true)` ne matchera jamais.",
            count($fautifs),
            implode("\n  ", $fautifs)
        ));
    }

    /** @return iterable<string> */
    private function fichiers(): iterable
    {
        foreach (self::RACINES as $racine) {
            $chemin = base_path($racine);

            if (! is_dir($chemin)) {
                continue;
            }

            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($chemin)) as $fichier) {
                if (! $fichier->isFile() || ! in_array($fichier->getExtension(), ['php', 'ts', 'tsx'], true)) {
                    continue;
                }

                foreach (self::EXCLUS as $exclu) {
                    if (str_contains($fichier->getPathname(), $exclu)) {
                        continue 2;
                    }
                }

                yield $fichier->getPathname();
            }
        }
    }

    private function relatif(string $chemin): string
    {
        return str_replace(base_path() . '/', '', $chemin);
    }
}
