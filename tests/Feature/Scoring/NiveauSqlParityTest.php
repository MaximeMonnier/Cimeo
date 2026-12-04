<?php

namespace Tests\Feature\Scoring;

use App\Support\NiveauOpportunite;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Parité PHP ↔ SQL du classement en niveaux.
 *
 * `NiveauOpportunite` classe deux fois : en PHP (`fromScore()`, à l'écriture d'un score) et en SQL
 * (`sqlCase()`, pour reclasser la colonne stockée). Les deux doivent répondre la même chose, sinon
 * `scores:recalculer-niveaux` écrit un niveau que `ScoreReprise` n'aurait jamais produit — et rien ne le
 * signale, puisque les écrans lisent la colonne.
 *
 * ⚠️ Tourne sur la connexion de TEST, et ne touche aucune table : le corpus est construit par
 * `UNION ALL`. Se skippe proprement si MySQL est injoignable.
 */
#[Group('mysql')]
class NiveauSqlParityTest extends TestCase
{
    /** Score minimum du score de reprise sur une entreprise en procédure (somme des planchers de ses cinq critères, `ScoreReprise`). */
    private const SCORE_PLANCHER = 36;

    /**
     * ⚠️ Le skip est posé DANS les deux tests qui interrogent MySQL, pas dans `setUp()` :
     * `test_chaque_niveau_est_atteignable` n'a besoin d'aucune base, et c'est précisément le garde
     * du bug corrigé ici. En `setUp()`, une base injoignable l'aurait fait passer pour « ignoré ».
     */
    private function exigerMysql(): void
    {
        try {
            DB::connection()->getPdo();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL injoignable — parité PHP/SQL non vérifiable : '.$e->getMessage());
        }
    }

    public function test_le_sql_classe_comme_php_sur_toute_l_echelle(): void
    {
        $this->exigerMysql();

        // 0 à 100 : le score de reprise ne descend pas sous 36 aujourd'hui, mais une borne se juge sur
        // l'échelle entière — c'est en la supposant pleine qu'on a rendu `low` inatteignable.
        $scores = range(0, 100);

        $union = implode(' UNION ALL ', array_map(
            fn (int $s) => "SELECT {$s} AS score",
            $scores
        ));

        $rows = DB::select(
            'SELECT score, '.NiveauOpportunite::sqlCase('score')." AS niveau FROM ({$union}) t"
        );

        $divergences = [];

        foreach ($rows as $row) {
            $php = NiveauOpportunite::fromScore((int) $row->score);

            if ($php !== $row->niveau) {
                $divergences[] = sprintf('score %d → PHP « %s » vs SQL « %s »', $row->score, $php, $row->niveau);
            }
        }

        $this->assertSame([], $divergences, sprintf(
            "%d score(s) classés différemment :\n  %s",
            count($divergences),
            implode("\n  ", $divergences)
        ));
    }

    /** Un score absent doit rester sans niveau — `vendeur_potentiels.opportunity_score` est nullable. */
    public function test_un_score_nul_ne_recoit_aucun_niveau(): void
    {
        $this->exigerMysql();

        $niveau = DB::selectOne(
            'SELECT '.NiveauOpportunite::sqlCase('score').' AS niveau FROM (SELECT NULL AS score) t'
        )->niveau;

        $this->assertNull($niveau);
    }

    /** Chaque niveau déclaré doit être atteignable — c'est exactement ce qui manquait à `low`. */
    public function test_chaque_niveau_est_atteignable(): void
    {
        // ⚠️ Balayage sur l'échelle RÉELLE du scorer, pas sur 0-100. Chaque critère a un minimum
        //    non nul sur une entreprise en procédure : le score plancher est 36. Tester depuis 0
        //    rendrait `low` trivialement atteignable par le `default` — soit exactement l'angle
        //    mort qui l'a laissé à 5 entreprises sur 42 752.
        $produits = array_unique(array_map(
            fn (int $s) => NiveauOpportunite::fromScore($s),
            range(self::SCORE_PLANCHER, 100)
        ));

        sort($produits);
        $attendus = NiveauOpportunite::NIVEAUX;
        sort($attendus);

        $this->assertSame($attendus, array_values($produits));
    }
}
