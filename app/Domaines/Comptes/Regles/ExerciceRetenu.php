<?php

namespace App\Domaines\Comptes\Regles;

/**
 * Un exercice par SIREN et par année de clôture, la clôture la plus tardive gardée (R38, ADR-015) :
 * deux exercices sous une même année, dont l'un plus court après un changement de date de clôture,
 * n'en font qu'un.
 */
final class ExerciceRetenu
{
    /**
     * Les comptes consolidés sont écartés : ils décrivent le groupe, non l'unité du SIREN. À date
     * de clôture égale, la première ligne lue est gardée.
     *
     * @template T of ExerciceLu
     *
     * @param  iterable<T>  $lignes
     * @return array<string, T> par clé `siren|année` (`cle()`)
     */
    public static function retenir(iterable $lignes): array
    {
        $retenus = [];

        foreach ($lignes as $ligne) {
            if ($ligne->consolide) {
                continue;
            }

            $cle = self::cle($ligne->siren, $ligne->annee());

            if (! isset($retenus[$cle]) || $ligne->dateCloture->greaterThan($retenus[$cle]->dateCloture)) {
                $retenus[$cle] = $ligne;
            }
        }

        return $retenus;
    }

    public static function cle(string $siren, int $annee): string
    {
        return "{$siren}|{$annee}";
    }
}
