<?php

namespace App\Domaines\Commun\Comparaison;

/**
 * Ce qu'un domaine décrit pour comparer son nouveau code à l'ancien (ADR-011). Les valeurs se
 * comparent en chaîne : au domaine de les normaliser (`1.5` et `'1.50'` diffèrent).
 */
interface Comparable
{
    /**
     * @return iterable<int|string> clés de l'échantillon, choisies par le domaine
     */
    public function cles(int $echantillon): iterable;

    /**
     * @return array<string, scalar|null> colonnes écrites par l'ancien code
     */
    public function ancien(int|string $cle): array;

    /**
     * Données du nouveau calcul, hors transaction : la porte est permise, rien ne s'écrit.
     */
    public function preparer(int|string $cle): mixed;

    /**
     * Dans une transaction annulée, porte refusée : ne valide jamais cette transaction.
     *
     * @return array<string, scalar|null> colonnes que le nouveau code écrirait, mêmes clés que `ancien()`
     */
    public function nouveau(int|string $cle, mixed $prepare): array;
}
