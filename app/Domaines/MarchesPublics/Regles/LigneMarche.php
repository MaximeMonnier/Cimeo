<?php

namespace App\Domaines\MarchesPublics\Regles;

use Carbon\CarbonImmutable;

/**
 * Une ligne du fichier consolidé des DECP : un marché, un titulaire, une modification. Porte la
 * reconnaissance des colonnes (leur nom varie selon l'année et la source) et les bornes (R66) : une
 * valeur hors borne est écrite vide et comptée, la ligne est gardée.
 */
final readonly class LigneMarche
{
    /** Longueur de `public_contracts.uid` : au-delà, l'identifiant est corrompu à la source. */
    public const UID_LONGUEUR_MAX = 100;

    public const NOTIFICATION_MIN = '2010-01-01';

    public const DUREE_MOIS_MIN = 1;

    public const DUREE_MOIS_MAX = 360;

    public const MONTANT_MIN = 1.0;

    /** Exclu. */
    public const MONTANT_MAX = 1_000_000_000.0;

    /** Plus grand `modification_id` que porte sa colonne (`smallint unsigned`). */
    private const MODIFICATION_MAX = 65535;

    private const OBJET_LONGUEUR_MAX = 500;

    /** Nom d'une colonne du fichier, comparé en minuscules, vers la colonne du marché. */
    private const ALIAS = [
        'titulaires.id' => 'titulaire_id',
        'titulaire.id' => 'titulaire_id',
        'titulaireid' => 'titulaire_id',
        'titulaire_id' => 'titulaire_id',
        'acheteur.id' => 'acheteur_id',
        'acheteurid' => 'acheteur_id',
        'acheteur_id' => 'acheteur_id',
        'montant' => 'montant',
        'dureemois' => 'duree_mois',
        'duree_mois' => 'duree_mois',
        'dureemoisestimee' => 'duree_mois',
        'dureeenmoisdumarcheouaccord' => 'duree_mois',
        'datenotification' => 'date_notification',
        'date_notification' => 'date_notification',
        'objet' => 'objet',
        'uid' => 'uid',
        'id' => 'uid',
        'modification' => 'modification',
        'modificationid' => 'modification',
        'modification_id' => 'modification',
        'modificationidentifiant' => 'modification',
    ];

    /**
     * @param  int  $bornees  valeurs de la ligne écrites vides parce qu'elles sortent des bornes
     */
    public function __construct(
        public string $uid,
        public string $siren,
        public ?float $montant,
        public ?int $dureeMois,
        public ?string $dateNotification,
        public ?string $objet,
        public ?string $acheteurSiret,
        public int $modificationId,
        public int $bornees,
    ) {}

    /**
     * Colonne du marché → nom de la colonne du fichier. Le premier nom reconnu gagne, sauf pour
     * l'identifiant : une colonne `uid` explicite l'emporte sur l'alias `id`.
     *
     * @param  list<string>  $entetes
     * @return array<string, string>|null null : le titulaire ou l'identifiant manque, le fichier n'est pas des DECP
     */
    public static function colonnes(array $entetes): ?array
    {
        $colonnes = [];

        foreach ($entetes as $entete) {
            $colonne = self::ALIAS[strtolower($entete)] ?? null;

            if ($colonne !== null && ! isset($colonnes[$colonne])) {
                $colonnes[$colonne] = $entete;
            }

            if (strtolower($entete) === 'uid') {
                $colonnes['uid'] = $entete;
            }
        }

        return isset($colonnes['titulaire_id'], $colonnes['uid']) ? $colonnes : null;
    }

    /**
     * SIREN du titulaire : les 9 premiers chiffres d'un SIRET, ou un SIREN.
     *
     * @param  array<string, string>  $ligne  colonnes du fichier → valeurs
     * @param  array<string, string>  $colonnes  `colonnes()`
     */
    public static function sirenDuTitulaire(array $ligne, array $colonnes): ?string
    {
        $chiffres = preg_replace('/\D/', '', $ligne[$colonnes['titulaire_id']]) ?? '';

        return match (strlen($chiffres)) {
            14 => substr($chiffres, 0, 9),
            9 => $chiffres,
            default => null,
        };
    }

    /**
     * @param  array<string, string>  $ligne  colonnes du fichier → valeurs
     * @param  array<string, string>  $colonnes  `colonnes()`
     * @param  CarbonImmutable  $le  jour de l'import : plus grande date de notification admise
     * @return self|null null : identifiant vide ou corrompu, la ligne n'a pas de clé
     */
    public static function lire(array $ligne, array $colonnes, string $siren, CarbonImmutable $le): ?self
    {
        $uid = trim($ligne[$colonnes['uid']]);

        if ($uid === '' || mb_strlen($uid) > self::UID_LONGUEUR_MAX) {
            return null;
        }

        $bornees = 0;
        $montant = self::montant(self::valeur($ligne, $colonnes, 'montant'));
        $duree = self::entier(self::valeur($ligne, $colonnes, 'duree_mois'));
        $notification = self::date(self::valeur($ligne, $colonnes, 'date_notification'));

        if ($montant !== null && ($montant < self::MONTANT_MIN || $montant >= self::MONTANT_MAX)) {
            $montant = null;
            $bornees++;
        }

        if ($duree !== null && ($duree < self::DUREE_MOIS_MIN || $duree > self::DUREE_MOIS_MAX)) {
            $duree = null;
            $bornees++;
        }

        if ($notification !== null && ($notification < self::NOTIFICATION_MIN || $notification > $le->toDateString())) {
            $notification = null;
            $bornees++;
        }

        $objet = mb_substr(trim(self::valeur($ligne, $colonnes, 'objet')), 0, self::OBJET_LONGUEUR_MAX);
        $acheteur = preg_replace('/\D/', '', self::valeur($ligne, $colonnes, 'acheteur_id')) ?? '';

        return new self(
            uid: $uid,
            siren: $siren,
            montant: $montant,
            dureeMois: $duree,
            dateNotification: $notification,
            objet: $objet === '' ? null : $objet,
            acheteurSiret: strlen($acheteur) >= 9 ? substr($acheteur, 0, 14) : null,
            modificationId: min(self::MODIFICATION_MAX, max(0, (int) trim(self::valeur($ligne, $colonnes, 'modification')))),
            bornees: $bornees,
        );
    }

    /**
     * @param  array<string, string>  $ligne
     * @param  array<string, string>  $colonnes
     */
    private static function valeur(array $ligne, array $colonnes, string $colonne): string
    {
        return isset($colonnes[$colonne]) ? $ligne[$colonnes[$colonne]] : '';
    }

    private static function montant(string $valeur): ?float
    {
        $propre = str_replace([' ', ',', '€'], ['', '.', ''], trim($valeur));

        return is_numeric($propre) ? (float) $propre : null;
    }

    private static function entier(string $valeur): ?int
    {
        $propre = trim($valeur);

        return preg_match('/^-?\d+$/', $propre) === 1 ? (int) $propre : null;
    }

    /** `AAAA-MM-JJ` (heure éventuelle ignorée) ou `JJ/MM/AAAA`, `JJ-MM-AAAA` ; null pour tout le reste, jour inexistant compris. */
    private static function date(string $valeur): ?string
    {
        $valeur = trim($valeur);

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[T ].*)?$/', $valeur, $p) === 1) {
            [$annee, $mois, $jour] = [$p[1], $p[2], $p[3]];
        } elseif (preg_match('/^(\d{2})[\/-](\d{2})[\/-](\d{4})$/', $valeur, $p) === 1) {
            [$annee, $mois, $jour] = [$p[3], $p[2], $p[1]];
        } else {
            return null;
        }

        return checkdate((int) $mois, (int) $jour, (int) $annee) ? "{$annee}-{$mois}-{$jour}" : null;
    }
}
