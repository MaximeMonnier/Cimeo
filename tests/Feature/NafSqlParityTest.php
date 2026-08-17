<?php

namespace Tests\Feature;

use App\Services\NafService;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\NafCorpus;
use Tests\TestCase;

/**
 * Parité PHP ↔ SQL du classement en familles.
 *
 * `NafService` classe deux fois : en PHP (`famille()`) et en SQL (`buildFamilleSQL()`, utilisé
 * pour agréger 1,3 M d'annonces). Les deux doivent répondre la même chose sur le même code —
 * sinon un écran contredit l'autre sans que rien ne le signale.
 *
 * ⚠️ Tourne sur MySQL, jamais sur la connexion de test par défaut : `phpunit.xml` force SQLite,
 * qui n'a pas de fonction `LEFT()`. Le test se skippe proprement si MySQL est injoignable.
 */
#[Group('mysql')]
class NafSqlParityTest extends TestCase
{
    /** Au-delà, le UNION ALL devient inutilement lourd à parser. */
    private const CHUNK = 400;

    private NafService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new NafService();

        try {
            DB::connection('mysql')->getPdo();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL injoignable — parité PHP/SQL non vérifiable : ' . $e->getMessage());
        }
    }

    /**
     * Le contrat : UNE seule expression classe comme PHP, sur les deux formats.
     *
     * Depuis la phase 3 il n'y a plus de mode `withDot` — chaque préfixe est émis dans ses deux
     * formes. C'est ce qui a supprimé le quirk qui misclassait 11 397 cessions sur 120 395.
     */
    public function test_le_sql_classe_comme_php_sur_les_deux_formats(): void
    {
        $divergences = $this->compare(NafCorpus::codes());

        $this->assertSame([], $divergences, $this->format($divergences, 'les deux formats'));
    }

    /** Le `REPLACE()` rendait la colonne non indexable — il ne doit pas réapparaître. */
    public function test_l_expression_reste_indexable(): void
    {
        $this->assertStringNotContainsString(
            'REPLACE',
            $this->service->buildFamilleSQL('code_naf'),
            'Un REPLACE() sur la colonne annule tout index (PATTERNS.md §6 Technique 5).'
        );
    }

    public function test_null_et_chaine_vide_tombent_dans_le_catch_all(): void
    {
        $case = $this->service->buildFamilleSQL('code_naf');

        $rows = DB::connection('mysql')->select(
            "SELECT code_naf, ({$case}) AS famille FROM (SELECT NULL AS code_naf UNION ALL SELECT '') t"
        );

        $attendu = $this->service->familleSlug('');

        foreach ($rows as $row) {
            $this->assertSame($attendu, $row->famille, 'NULL / vide doivent tomber dans le catch-all.');
        }
    }

    /**
     * @param  string[]  $codes
     * @return string[] descriptions des divergences
     */
    private function compare(array $codes): array
    {
        $connection  = DB::connection('mysql');
        $case        = $this->service->buildFamilleSQL('code_naf');
        $divergences = [];

        foreach (array_chunk($codes, self::CHUNK) as $chunk) {
            $select = implode(' UNION ALL ', array_map(
                fn (string $code) => 'SELECT ' . $connection->getPdo()->quote($code) . ' AS code_naf',
                $chunk
            ));

            foreach ($connection->select("SELECT code_naf, ({$case}) AS famille FROM ({$select}) t") as $row) {
                $php = $this->service->familleSlug($row->code_naf);

                if ($php !== $row->famille) {
                    $divergences[] = "{$row->code_naf} : PHP='{$php}' SQL='{$row->famille}'";
                }
            }
        }

        return $divergences;
    }

    /** @param string[] $divergences */
    private function format(array $divergences, string $mode): string
    {
        return sprintf(
            "%d divergence(s) PHP/SQL en %s :\n  %s",
            count($divergences),
            $mode,
            implode("\n  ", array_slice($divergences, 0, 20))
        );
    }
}
