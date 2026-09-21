<?php

namespace Tests;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Traits qui DÉTRUISENT le schéma de la connexion courante.
     * `RefreshDatabase` exécute un `migrate:fresh` — sur la base de développement, c'est
     * l'incident du 2026-08-17 : 37 tables vidées, ~6 M de lignes perdues (`tests/CLAUDE.md` §1).
     */
    private const TRAITS_DESTRUCTEURS = [
        RefreshDatabase::class,
        DatabaseMigrations::class,
        DatabaseTruncation::class,
    ];

    /** Seules bases sur lesquelles ces traits ont le droit de s'exécuter. */
    private const BASES_AUTORISEES = [':memory:'];

    /** Suffixes acceptés en plus, pour ne pas figer un nom unique. */
    private const SUFFIXES_AUTORISES = ['_test', '_testing'];

    /**
     * Point d'accroche choisi à dessein : l'application existe déjà (donc la connexion est
     * résolue), mais `setUpTraits()` n'a pas encore amorcé `RefreshDatabase`. Contrôler après
     * `setUp()` arriverait après le `migrate:fresh` — trop tard.
     */
    protected function setUpTraits(): array
    {
        $this->refuserUneBaseNonDeTest();

        return parent::setUpTraits();
    }

    /**
     * ⚠️ Ce garde-fou est le SEUL mécanisme qui rende l'incident impossible, quelle que soit la
     *    raison pour laquelle la redirection de base a échoué (`.env.testing` non chargé, variable
     *    du conteneur qui gagne, config mise en cache…). Une redirection qui ne prend pas ne lève
     *    rien par elle-même : elle laisse simplement les tests détruire la base de développement.
     *    Ne jamais le désactiver « le temps de faire tourner la suite ».
     */
    private function refuserUneBaseNonDeTest(): void
    {
        if (! array_intersect(self::TRAITS_DESTRUCTEURS, class_uses_recursive(static::class))) {
            return;
        }

        $base = (string) DB::connection()->getDatabaseName();

        if ($this->estUneBaseDeTest($base)) {
            return;
        }

        throw new RuntimeException(sprintf(
            "REFUS : %s détruirait le schéma de la base « %s » (connexion « %s »).\n"
            . "Cette base n'est pas une base de test — un `migrate:fresh` y a déjà coûté ~6 M de lignes.\n"
            . "Attendu : « :memory: » ou un nom finissant par %s.\n"
            . "Voir tests/CLAUDE.md §1 avant de toucher à la configuration de test.",
            class_basename(static::class),
            $base,
            DB::getDefaultConnection(),
            implode(' ou ', self::SUFFIXES_AUTORISES)
        ));
    }

    private function estUneBaseDeTest(string $base): bool
    {
        if (in_array($base, self::BASES_AUTORISEES, true)) {
            return true;
        }

        // Une base SQLite sur fichier est nommée par son chemin — c'est son nom de fichier qui compte.
        $nom = basename($base, '.sqlite');

        foreach (self::SUFFIXES_AUTORISES as $suffixe) {
            if (str_ends_with($nom, $suffixe)) {
                return true;
            }
        }

        return false;
    }
}
