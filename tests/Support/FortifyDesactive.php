<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Assert;

/**
 * Ignore les tests du starter Breeze qui portent sur des fonctionnalités Fortify
 * **désactivées volontairement** (`config/fortify.php`, `FortifyServiceProvider`).
 *
 * ⚠️ La condition est l'ABSENCE RÉELLE (route non déclarée, liaison non enregistrée), jamais une
 * liste de noms en dur : réactiver une fonctionnalité fait donc reprendre ses tests toute seule.
 * L'authentification multi-utilisateurs est au programme de la Phase 3 — d'où l'ignorance plutôt
 * que la suppression.
 */
final class FortifyDesactive
{
    public static function skipSiRouteAbsente(string ...$routes): void
    {
        $absentes = array_values(array_filter($routes, fn (string $r) => ! Route::has($r)));

        if ($absentes === []) {
            return;
        }

        Assert::markTestSkipped(sprintf(
            'Fonctionnalité Fortify désactivée : route %s non déclarée (config/fortify.php). '
            . 'Test du starter Breeze conservé pour la Phase 3.',
            implode(', ', $absentes)
        ));
    }

    /** Cas des écrans Fortify : la route existe, mais aucune vue n'est enregistrée pour elle. */
    public static function skipSiVueNonEnregistree(string $contrat): void
    {
        if (app()->bound($contrat)) {
            return;
        }

        Assert::markTestSkipped(sprintf(
            'Écran Fortify non enregistré : %s sans liaison (FortifyServiceProvider ne déclare que '
            . 'loginView). Test du starter Breeze conservé pour la Phase 3.',
            class_basename($contrat)
        ));
    }
}
