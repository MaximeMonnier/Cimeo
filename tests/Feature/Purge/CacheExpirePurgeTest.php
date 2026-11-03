<?php

namespace Tests\Feature\Purge;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Purge quotidienne des entrées expirées de la table `cache` (store `database`) par
 * `cache:purge-expired`, à blanc sans `--execute`.
 */
class CacheExpirePurgeTest extends TestCase
{
    use RefreshDatabase;

    private function entree(string $key, int $expiration): array
    {
        return ['key' => $key, 'value' => 's:1:"x";', 'expiration' => $expiration];
    }

    private function inserer(array $lignes): void
    {
        foreach (array_chunk($lignes, 500) as $lot) {
            DB::table('cache')->insert($lot);
        }
    }

    private function cles(): array
    {
        return DB::table('cache')->orderBy('key')->pluck('key')->all();
    }

    public function test_sans_execute_rien_n_est_supprime(): void
    {
        $this->inserer([
            $this->entree('expiree', time() - 3600),
            $this->entree('valide', time() + 3600),
        ]);

        $this->artisan('cache:purge-expired')->assertSuccessful();

        $this->assertSame(['expiree', 'valide'], $this->cles());
    }

    public function test_avec_execute_seule_l_entree_expiree_part(): void
    {
        $this->inserer([
            $this->entree('expiree', time() - 3600),
            $this->entree('valide', time() + 3600),
        ]);

        $this->artisan('cache:purge-expired', ['--execute' => true])->assertSuccessful();

        $this->assertSame(['valide'], $this->cles());
    }

    public function test_la_purge_passe_par_lots(): void
    {
        $lignes = [];
        for ($i = 0; $i < 2500; $i++) {
            $lignes[] = $this->entree("expiree-{$i}", time() - 3600);
        }
        $this->inserer($lignes);

        $suppressions = 0;
        DB::listen(function (QueryExecuted $requete) use (&$suppressions) {
            if (str_starts_with(strtolower($requete->sql), 'delete')) {
                $suppressions++;
            }
        });

        $this->artisan('cache:purge-expired', ['--execute' => true])
            ->expectsOutputToContain('2500 entrées supprimées')
            ->assertSuccessful();

        $this->assertSame(0, DB::table('cache')->where('expiration', '<', time())->count());
        // 1000, 1000 puis 500 : la boucle s'arrête sur le premier lot incomplet.
        $this->assertSame(3, $suppressions);
    }
}
