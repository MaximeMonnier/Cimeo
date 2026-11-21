<?php

namespace App\Domaines\Commun\AppelsExternes\DataGouv;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;

/**
 * Fichiers mensuels de l'INSEE publiés sur data.gouv.fr : les archives CSV des unités légales et
 * des établissements, dont l'adresse change chaque mois (ADR-013).
 */
final class FichiersSirene
{
    public const SERVICE = 'datagouv';

    public const SERVICE_FICHIERS = 'datagouv_fichiers';

    public const FICHIERS = ['StockUniteLegale', 'StockEtablissement'];

    /** Types servis pour une archive : le second par un serveur qui ne reconnaît pas le zip. */
    public const TYPES_ACCEPTES = ['application/zip', 'application/octet-stream'];

    /** Seul format des archives CSV : data.gouv.fr ne donne `csv` qu'aux dessins de fichier. */
    private const FORMAT = 'zip';

    private const MOIS = [
        'janvier' => 1, 'février' => 2, 'mars' => 3, 'avril' => 4, 'mai' => 5, 'juin' => 6,
        'juillet' => 7, 'août' => 8, 'septembre' => 9, 'octobre' => 10, 'novembre' => 11, 'décembre' => 12,
    ];

    /**
     * Pour chaque fichier, la ressource du mois le plus récent : titre « Sirene : Fichier <nom> - <date> »,
     * ce qui écarte les historiques (`StockUniteLegaleHistorique - …`), au format `zip`, ce qui
     * écarte le parquet.
     *
     * @return array<'StockUniteLegale'|'StockEtablissement', array{adresse: string, taille: int, mois: string}>
     *
     * @throws EchecAppelExterne
     */
    public static function duMois(Porte $porte): array
    {
        // Aucun statut introuvable : la fiche d'un jeu publié doit exister, un 404 est un refus.
        $reponse = $porte->envoyer(self::SERVICE, new DataGouvConnecteur, new LireJeuSirene, [LireJeuSirene::CHAMP_ATTENDU], []);
        $ressources = is_array($reponse->corps['resources']) ? $reponse->corps['resources'] : [];
        $fichiers = [];

        foreach (self::FICHIERS as $nom) {
            $fichiers[$nom] = self::ressource($ressources, $nom, $reponse->statut);
        }

        return $fichiers;
    }

    /**
     * Une archive déjà présente, de la taille annoncée par data.gouv.fr, n'est pas retéléchargée :
     * un chargement échoué la relit au passage suivant (fichiers gardés dans un volume, ADR-013).
     *
     * @param  int  $taille  taille annoncée de la ressource (`duMois()`)
     * @return bool vrai : téléchargée ; faux : déjà présente et complète
     *
     * @throws EchecAppelExterne
     */
    public static function telecharger(Porte $porte, string $adresse, int $taille, string $chemin): bool
    {
        if (is_file($chemin) && filesize($chemin) === $taille) {
            return false;
        }

        $porte->telecharger(self::SERVICE_FICHIERS, new DataGouvConnecteur, new TelechargerFichier($adresse), $chemin, self::TYPES_ACCEPTES);

        return true;
    }

    /**
     * @param  array<array-key, mixed>  $ressources
     * @return array{adresse: string, taille: int, mois: string}
     *
     * @throws EchecAppelExterne
     */
    private static function ressource(array $ressources, string $nom, int $statut): array
    {
        $prefixe = "Sirene : Fichier {$nom} - ";
        $retenue = null;

        foreach ($ressources as $ressource) {
            $titre = is_array($ressource) ? ($ressource['title'] ?? null) : null;

            if (! is_string($titre) || ! str_starts_with($titre, $prefixe) || ($ressource['format'] ?? null) !== self::FORMAT) {
                continue;
            }

            $mois = self::mois(substr($titre, strlen($prefixe)));

            if ($mois === null) {
                throw new EchecAppelExterne(self::SERVICE, $statut, "mois illisible : {$titre}");
            }

            if ($retenue === null || $mois > $retenue['mois']) {
                $retenue = ['ressource' => $ressource, 'mois' => $mois];
            }
        }

        if ($retenue === null) {
            throw new EchecAppelExterne(self::SERVICE, $statut, "ressource absente : {$nom}");
        }

        $adresse = $retenue['ressource']['url'] ?? null;
        $taille = $retenue['ressource']['filesize'] ?? null;

        if (! is_string($adresse) || ! TelechargerFichier::adresseAdmise($adresse) || ! is_int($taille) || $taille <= 0) {
            throw new EchecAppelExterne(self::SERVICE, $statut, "ressource mal formée : {$nom}");
        }

        return ['adresse' => $adresse, 'taille' => $taille, 'mois' => $retenue['mois']];
    }

    /** « 01 novembre 2026 » → `2026-11-01` ; null pour toute autre forme. */
    private static function mois(string $date): ?string
    {
        if (preg_match('/^(\d{2}) (\p{L}+) (\d{4})$/u', $date, $parties) !== 1) {
            return null;
        }

        $mois = self::MOIS[$parties[2]] ?? null;

        if ($mois === null || ! checkdate($mois, (int) $parties[1], (int) $parties[3])) {
            return null;
        }

        return sprintf('%s-%02d-%s', $parties[3], $mois, $parties[1]);
    }
}
