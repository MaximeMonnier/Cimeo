<?php

namespace App\Domaines\Presse\Regles;

use App\Domaines\Identite\Regles\Departement;
use App\Models\MaNews;

/**
 * Ce qui sert à chercher le SIREN de la cible d'un article (R86) : son nom, et le département que dit
 * sa ville quand elle en nomme un. Écrit ici une fois, lu par le rattachement et par la comparaison.
 */
final class CibleDeLArticle
{
    /**
     * @return array{nom: string, departement: string|null}
     */
    public static function recherche(MaNews $article): array
    {
        return ['nom' => (string) $article->cible, 'departement' => Departement::duTexte($article->ville)];
    }
}
