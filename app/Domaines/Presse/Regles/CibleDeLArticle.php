<?php

namespace App\Domaines\Presse\Regles;

use App\Domaines\Identite\Regles\Departement;
use App\Models\MaNews;

/**
 * Ce qui sert à chercher le SIREN de la cible d'un article (R86) : son nom, le département que dit
 * sa ville quand elle en nomme un, et aucun code postal (l'analyse n'en écrit pas). Les clés sont les
 * paramètres de `SirenParLeNom::chercher()` : le rattachement et la comparaison l'appellent par
 * `chercher(...CibleDeLArticle::recherche($article))`, la règle n'étant écrite qu'ici.
 */
final class CibleDeLArticle
{
    /**
     * @return array{nom: string, codePostal: null, departement: string|null}
     */
    public static function recherche(MaNews $article): array
    {
        return ['nom' => (string) $article->cible, 'codePostal' => null, 'departement' => Departement::duTexte($article->ville)];
    }
}
