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
     * Contrôle 2 — toute constante dont le nom parle de familles ne contient que des slugs réels.
     *
     * Cible précisément le motif qui a produit le bug : une liste de familles en dur, comparée
     * par `in_array(..., true)`.
     *
     * @test
     */
    public function test_les_constantes_de_familles_ne_citent_que_des_slugs_reels(): void
    {
        $connus  = array_keys(config('naf.familles', []));
        $fautifs = [];

        foreach ($this->fichiers() as $chemin) {
            $contenu = file_get_contents($chemin);

            // `const XXX_FAMILLES = [ … ];` — nom se TERMINANT par FAMILLES (pluriel).
            // ⚠️ Pas `\w*FAMILLES?\w*` : ça attrapait `FAMILLE_TO_ENUM` de `BodaccScanService`,
            //    qui mappe le `familleavis` BODACC — homonyme sans aucun rapport avec nos familles.
            if (! preg_match_all('/const\s+\w*FAMILLES\s*=\s*\[(.*?)\];/s', $contenu, $blocs, PREG_OFFSET_CAPTURE)) {
                continue;
            }

            foreach ($blocs[1] as [$corps, $offsetBloc]) {
                // ⚠️ Retirer les commentaires AVANT d'extraire : une apostrophe française dans un
                //    commentaire (« est déjà ») se lit sinon comme un littéral.
                $corps = preg_replace('~//[^\n]*|/\*.*?\*/~s', '', $corps);

                preg_match_all("/['\"]([^'\"]+)['\"]/", $corps, $valeurs);

                foreach ($valeurs[1] as $valeur) {
                    if (in_array($valeur, $connus, true)) {
                        continue;
                    }

                    $ligne     = substr_count(substr($contenu, 0, $offsetBloc), "\n") + 1;
                    $fautifs[] = sprintf('%s:~%d → %s', $this->relatif($chemin), $ligne, $valeur);
                }
            }
        }

        $this->assertSame([], $fautifs, sprintf(
            "%d valeur(s) inconnue(s) dans une constante de familles :\n  %s\n\n"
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
