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
     * Le contrat réel : `withDot: true` doit classer comme PHP, quel que soit le format stocké
     * (la colonne `code_naf` est mixte en base — pointée et non pointée coexistent).
     */
    public function test_le_sql_classe_comme_php_avec_withdot(): void
    {
        $divergences = $this->compare(NafCorpus::codes(), withDot: true);

        $this->assertSame([], $divergences, $this->format($divergences, 'withDot: true'));
    }

    /**
     * `withDot: false` n'est correct que sur des codes SANS point.
     *
     * ⚠️ Ce test fige la limite du mode, il ne la corrige pas : `CessionsRepository` l'applique
     * aujourd'hui à une colonne mixte (`$familleSqlNoDot`), ce qui misclasse 11 397 cessions
     * sur 120 395. Écart connu, traité en phase 3.
     */
    public function test_le_sql_classe_comme_php_sans_withdot_sur_codes_non_pointes(): void
    {
        $nonPointes = array_values(array_filter(
            NafCorpus::codes(),
            fn (string $code) => ! str_contains($code, '.')
        ));

        $divergences = $this->compare($nonPointes, withDot: false);

        $this->assertSame([], $divergences, $this->format($divergences, 'withDot: false'));
    }

    public function test_null_et_chaine_vide_tombent_dans_le_catch_all(): void
    {
        $case = $this->service->buildFamilleSQL('code_naf', withDot: true);

        $rows = DB::connection('mysql')->select(
            "SELECT code_naf, ({$case}) AS famille FROM (SELECT NULL AS code_naf UNION ALL SELECT '') t"
        );

        $attendu = $this->service->famille('');

        foreach ($rows as $row) {
            $this->assertSame($attendu, $row->famille, 'NULL / vide doivent tomber dans le catch-all.');
        }
    }

    /**
     * @param  string[]  $codes
     * @return string[] descriptions des divergences
     */
    private function compare(array $codes, bool $withDot): array
    {
        $connection  = DB::connection('mysql');
        $case        = $this->service->buildFamilleSQL('code_naf', withDot: $withDot);
        $divergences = [];

        foreach (array_chunk($codes, self::CHUNK) as $chunk) {
            $select = implode(' UNION ALL ', array_map(
                fn (string $code) => 'SELECT ' . $connection->getPdo()->quote($code) . ' AS code_naf',
                $chunk
            ));

            foreach ($connection->select("SELECT code_naf, ({$case}) AS famille FROM ({$select}) t") as $row) {
                $php = $this->service->famille($row->code_naf);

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
