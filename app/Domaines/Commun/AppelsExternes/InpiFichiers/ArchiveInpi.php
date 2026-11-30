<?php

namespace App\Domaines\Commun\AppelsExternes\InpiFichiers;

use Generator;
use JsonMachine\Exception\JsonMachineException;
use JsonMachine\Items;
use JsonMachine\JsonDecoder\ExtJsonDecoder;
use ZipArchive;

/**
 * Lecture d'une archive de stock téléchargée par `ClientInpiFichiers` (ADR-015, § Fichiers de
 * l'INPI) : des fichiers `stock_NNNNNN.json`, chacun un tableau JSON, lus fiche par fiche dans
 * l'archive, sans extraction ni décodage d'un bloc (un fichier de 80 Mo en prendrait 792).
 */
final class ArchiveInpi
{
    private const ENTREE = '/^stock_\d+\.json$/';

    /**
     * @return list<string> les fichiers JSON de l'archive, dans l'ordre de leur nom
     *
     * @throws ArchiveIllisible archive illisible
     */
    public static function entrees(string $chemin): array
    {
        $archive = self::ouvrir($chemin);
        $entrees = [];

        try {
            for ($i = 0; $i < $archive->numFiles; $i++) {
                $nom = $archive->getNameIndex($i);

                if (is_string($nom) && preg_match(self::ENTREE, basename($nom)) === 1) {
                    $entrees[] = $nom;
                }
            }
        } finally {
            $archive->close();
        }

        sort($entrees, SORT_STRING);

        return $entrees;
    }

    /**
     * @return Generator<int, mixed> chaque élément du tableau JSON de l'entrée, décodé en tableau associatif
     *
     * @throws ArchiveIllisible archive ou entrée illisible
     * @throws JsonMachineException JSON coupé ou mal formé
     */
    public static function fiches(string $chemin, string $entree): Generator
    {
        $archive = self::ouvrir($chemin);
        $flux = $archive->getStream($entree);

        if ($flux === false) {
            $archive->close();

            throw new ArchiveIllisible("Entrée illisible : {$entree} dans {$chemin}");
        }

        try {
            yield from Items::fromStream($flux, ['decoder' => new ExtJsonDecoder(true)]);
        } finally {
            fclose($flux);
            $archive->close();
        }
    }

    private static function ouvrir(string $chemin): ZipArchive
    {
        $archive = new ZipArchive;
        $ouverte = $archive->open($chemin, ZipArchive::RDONLY);

        if ($ouverte !== true) {
            throw new ArchiveIllisible("Archive illisible ({$ouverte}) : {$chemin}");
        }

        return $archive;
    }
}
