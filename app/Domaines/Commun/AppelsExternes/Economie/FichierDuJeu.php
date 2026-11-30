<?php

namespace App\Domaines\Commun\AppelsExternes\Economie;

use Generator;
use RuntimeException;

/**
 * Lecture en flux d'un export CSV téléchargé par `TelechargerJeu` (séparateur `;`) : une ligne à la
 * fois, par nom de champ de l'en-tête.
 */
final class FichierDuJeu
{
    /**
     * @param  list<string>  $champs  champs que l'en-tête doit porter
     * @return Generator<int, array<string, string>> les champs de chaque ligne, par nom
     *
     * @throws RuntimeException fichier illisible, champ attendu absent de l'en-tête ou ligne tronquée
     */
    public static function lignes(string $chemin, array $champs): Generator
    {
        $flux = is_file($chemin) ? fopen($chemin, 'rb') : false;

        if ($flux === false) {
            throw new RuntimeException("Fichier du jeu illisible : {$chemin}");
        }

        try {
            $entete = fgetcsv($flux, separator: TelechargerJeu::SEPARATEUR, escape: '');

            if (! is_array($entete) || $entete === [null]) {
                throw new RuntimeException("En-tête absent : {$chemin}");
            }

            $entete = array_map(static fn (?string $champ): string => (string) $champ, $entete);
            $absents = array_diff($champs, $entete);

            if ($absents !== []) {
                throw new RuntimeException('Champs absents de '.basename($chemin).' : '.implode(', ', $absents));
            }

            $largeur = count($entete);

            while (($valeurs = fgetcsv($flux, separator: TelechargerJeu::SEPARATEUR, escape: '')) !== false) {
                if ($valeurs === [null]) {
                    continue;
                }

                if (count($valeurs) !== $largeur) {
                    throw new RuntimeException('Ligne de '.count($valeurs)." champs au lieu de {$largeur} : {$chemin}");
                }

                yield array_combine($entete, array_map(static fn (?string $valeur): string => (string) $valeur, $valeurs));
            }

            // `fgetcsv()` rend aussi `false` sur une lecture coupée : seule la fin du flux est une fin de fichier.
            if (! feof($flux)) {
                throw new RuntimeException("Lecture interrompue avant la fin : {$chemin}");
            }
        } finally {
            fclose($flux);
        }
    }
}
