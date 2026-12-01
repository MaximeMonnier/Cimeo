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

    /** Octets lus à la fois dans une entrée. */
    private const MORCEAU = 1048576;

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
            yield from Items::fromIterable(self::morceaux($flux), ['decoder' => new ExtJsonDecoder(true)]);
        } finally {
            fclose($flux);
            $archive->close();
        }
    }

    /**
     * Le contenu de l'entrée par morceaux. Des entrées du stock se terminent par `},` au lieu de
     * `}]`, la dernière fiche complète (#559) : une virgule finale tient lieu du `]` manquant. Une
     * entrée coupée au milieu d'une fiche reste mal formée, la fiche n'étant pas fermée.
     *
     * @param  resource  $flux
     * @return Generator<int, string>
     */
    private static function morceaux($flux): Generator
    {
        $retenu = '';

        while (! feof($flux)) {
            $lu = fread($flux, self::MORCEAU);

            if ($lu === false) {
                // Pas une fin d'entrée : une virgule retenue ne doit pas devenir `]` et taire les fiches restantes.
                throw new ArchiveIllisible('Lecture interrompue d\'une entrée');
            }

            // La fin du morceau (virgules, blancs) attend le suivant : seule la fin de l'entrée dit si elle est finale.
            $morceau = $retenu.$lu;
            $garde = strlen(rtrim($morceau, ", \t\r\n"));
            $retenu = substr($morceau, $garde);

            if ($garde > 0) {
                yield substr($morceau, 0, $garde);
            }
        }

        yield trim($retenu) === ',' ? ']' : $retenu;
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
