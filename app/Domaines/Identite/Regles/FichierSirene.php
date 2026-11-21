<?php

namespace App\Domaines\Identite\Regles;

use Generator;
use RuntimeException;
use ZipArchive;

/**
 * Lecture en flux d'une archive mensuelle de l'INSEE (`StockUniteLegale`, `StockEtablissement`) :
 * le CSV unique de l'archive est lu ligne à ligne par `ZipArchive::getStream()`, sans fichier
 * décompressé sur le disque.
 */
final class FichierSirene
{
    /**
     * @param  list<string>  $attendues  colonnes que l'en-tête doit porter
     * @return Generator<int, array<string, string>> chaque ligne, indexée par l'en-tête du fichier
     *
     * @throws RuntimeException archive illisible, sans CSV unique, ou colonne attendue absente
     */
    public static function lignes(string $zip, array $attendues): Generator
    {
        $archive = new ZipArchive;

        if ($archive->open($zip, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException("Archive illisible : {$zip}");
        }

        try {
            $flux = $archive->getStream(self::csv($archive, $zip));

            if ($flux === false) {
                throw new RuntimeException("CSV illisible dans l'archive : {$zip}");
            }

            try {
                yield from self::lire($flux, $attendues, $zip);
            } finally {
                fclose($flux);
            }
        } finally {
            $archive->close();
        }
    }

    private static function csv(ZipArchive $archive, string $zip): string
    {
        $noms = [];

        for ($rang = 0; $rang < $archive->numFiles; $rang++) {
            $nom = (string) $archive->getNameIndex($rang);

            if (str_ends_with(strtolower($nom), '.csv')) {
                $noms[] = $nom;
            }
        }

        if (count($noms) !== 1) {
            throw new RuntimeException(count($noms)." fichiers CSV dans l'archive au lieu d'un : {$zip}");
        }

        return $noms[0];
    }

    /**
     * @param  resource  $flux
     * @param  list<string>  $attendues
     * @return Generator<int, array<string, string>>
     */
    private static function lire($flux, array $attendues, string $zip): Generator
    {
        $entete = fgetcsv($flux, escape: '');

        if (! is_array($entete) || $entete === [null]) {
            throw new RuntimeException("En-tête absent : {$zip}");
        }

        $entete = array_map(static fn (?string $colonne): string => (string) $colonne, $entete);
        $absentes = array_diff($attendues, $entete);

        if ($absentes !== []) {
            throw new RuntimeException('Colonnes absentes de '.basename($zip).' : '.implode(', ', $absentes));
        }

        $largeur = count($entete);

        while (($valeurs = fgetcsv($flux, escape: '')) !== false) {
            if ($valeurs === [null]) {
                continue;
            }

            if (count($valeurs) !== $largeur) {
                throw new RuntimeException('Ligne de '.count($valeurs)." colonnes au lieu de {$largeur} : {$zip}");
            }

            yield array_combine($entete, array_map(static fn (?string $valeur): string => (string) $valeur, $valeurs));
        }

        // `fgetcsv()` rend aussi `false` sur une lecture coupée : seule la fin du flux est une fin de fichier.
        if (! feof($flux)) {
            throw new RuntimeException("Lecture interrompue avant la fin : {$zip}");
        }
    }
}
