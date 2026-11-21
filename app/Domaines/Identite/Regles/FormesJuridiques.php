<?php

namespace App\Domaines\Identite\Regles;

/**
 * Libellé d'une catégorie juridique INSEE (ADR-013), lu dans `config/formes_juridiques.php` :
 * abrégé de `courts` (5710 → « SAS »), sinon libellé du niveau III, sinon libellé du niveau II
 * des deux premiers chiffres, pour un code absent du niveau III (5200, 5400 du stock), sinon vide.
 */
final class FormesJuridiques
{
    public static function libelle(?string $code): ?string
    {
        $code = ValeurDiffusee::lire($code);

        if ($code === null) {
            return null;
        }

        $libelle = config("formes_juridiques.courts.{$code}")
            ?? config("formes_juridiques.libelles.{$code}")
            ?? config('formes_juridiques.niveau2.'.substr($code, 0, 2));

        return is_string($libelle) ? $libelle : null;
    }
}
