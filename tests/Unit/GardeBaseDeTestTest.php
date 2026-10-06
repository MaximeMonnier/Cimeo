<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * Garde de `Tests\TestCase` (`tests/CLAUDE.md` §1) : ce test ne porte aucun trait destructeur,
 * et la garde doit pourtant le couvrir.
 */
class GardeBaseDeTestTest extends TestCase
{
    public function test_la_garde_refuse_une_base_non_de_test_sans_trait_destructeur(): void
    {
        $connexion = DB::getDefaultConnection();
        config(["database.connections.{$connexion}.database" => 'laravel']);
        DB::purge($connexion);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('REFUS');

        $this->setUpTraits();
    }

    public function test_la_connexion_mysql_vise_la_base_de_test(): void
    {
        // La CI exporte `DB_DATABASE=laravel_testing` : sans cette base de dev posée à la main,
        // le test passerait même sans redirection.
        config(['database.connections.mysql.database' => 'laravel']);
        DB::purge('mysql');

        $this->setUpTraits();

        $this->assertSame('laravel_testing', DB::connection('mysql')->getDatabaseName());
    }
}
