<?php

namespace App\Domaines\Comptes\Regles;

use App\Domaines\Commun\AppelsExternes\Economie\TelechargerJeu;
use Carbon\CarbonImmutable;
use Generator;
use RuntimeException;

/**
 * Une ligne du jeu « Ratios financiers des entreprises (BCE / INPI) » de data.economie.gouv.fr :
 * un exercice d'un SIREN, d'un type de bilan. Les noms des champs sont ceux du catalogue du jeu
 * (`https://data.economie.gouv.fr/api/explore/v2.1/catalog/datasets/ratios_inpi_bce`, lus le
 * 2026-11-29), les mêmes dans l'export CSV et dans l'API des enregistrements.
 *
 * Seul le compte de résultat est lu (ADR-015) : chiffre d'affaires, excédent brut d'exploitation
 * (EBE) et résultat net. Les ratios d'endettement restent au lot 8.
 */
final readonly class LigneRatios
{
    public const SIREN = 'siren';

    public const DATE_CLOTURE = 'date_cloture_exercice';

    public const CHIFFRE_D_AFFAIRES = 'chiffre_d_affaires';

    public const EBE = 'ebe';

    public const RESULTAT_NET = 'resultat_net';

    public const CONFIDENTIALITE = 'confidentiality';

    public const TYPE_BILAN = 'type_bilan';

    /** @var list<string> */
    public const CHAMPS = [
        self::SIREN,
        self::DATE_CLOTURE,
        self::CHIFFRE_D_AFFAIRES,
        self::EBE,
        self::RESULTAT_NET,
        self::CONFIDENTIALITE,
        self::TYPE_BILAN,
    ];

    /**
     * Valeur de `type_bilan` des comptes consolidés (le jeu en porte trois : `C`, `S` et `K`) : ils
     * décrivent le groupe, non l'unité légale du SIREN. Sens supposé d'après les données (le SIREN
     * 552100554 porte 74 milliards de chiffre d'affaires en `K` et 0 en `C` pour un même exercice) ;
     * `C` complet et `S` simplifié sont lus de même, sans documentation lue.
     */
    public const TYPE_CONSOLIDE = 'K';

    /**
     * Seule valeur de `confidentiality` qui publie le compte de résultat : « Partiellement
     * confidentiel », « Partiellement confidentiel (RAPCAC) » et « Publication simplifiee » écrivent
     * `0` au chiffre d'affaires et à l'EBE, que la déclaration de confidentialité a retirés
     * (article L. 232-25 du code de commerce), tout en publiant le résultat net du bilan.
     */
    public const CONFIDENTIALITE_PUBLIQUE = 'Public';

    public function __construct(
        public string $siren,
        public CarbonImmutable $dateCloture,
        public ?int $chiffreAffaires,
        public ?int $ebe,
        public ?int $resultatNet,
        public bool $consolide,
    ) {}

    public function annee(): int
    {
        return $this->dateCloture->year;
    }

    /**
     * @param  array<string, mixed>  $champs  une ligne de l'export ou un enregistrement de l'API
     * @return self|null null : SIREN ou date de clôture illisible, la ligne ne se range sous aucun exercice
     */
    public static function depuis(array $champs): ?self
    {
        $siren = $champs[self::SIREN] ?? null;
        $date = self::date($champs[self::DATE_CLOTURE] ?? null);

        if (! is_string($siren) || preg_match('/^\d{9}$/', $siren) !== 1 || $date === null) {
            return null;
        }

        $compteDeResultatPublie = ($champs[self::CONFIDENTIALITE] ?? null) === self::CONFIDENTIALITE_PUBLIQUE;

        return new self(
            siren: $siren,
            dateCloture: $date,
            chiffreAffaires: $compteDeResultatPublie ? self::montant($champs[self::CHIFFRE_D_AFFAIRES] ?? null) : null,
            ebe: $compteDeResultatPublie ? self::montant($champs[self::EBE] ?? null) : null,
            resultatNet: self::montant($champs[self::RESULTAT_NET] ?? null),
            consolide: ($champs[self::TYPE_BILAN] ?? null) === self::TYPE_CONSOLIDE,
        );
    }

    /**
     * Lit l'export CSV du jeu en flux, une ligne à la fois.
     *
     * @return Generator<int, self|null> null : ligne illisible (`depuis()`)
     *
     * @throws RuntimeException fichier illisible, champ attendu absent de l'en-tête ou ligne tronquée
     */
    public static function lignesDuFichier(string $chemin): Generator
    {
        $flux = is_file($chemin) ? fopen($chemin, 'rb') : false;

        if ($flux === false) {
            throw new RuntimeException("Fichier des ratios illisible : {$chemin}");
        }

        try {
            $entete = fgetcsv($flux, separator: TelechargerJeu::SEPARATEUR, escape: '');

            if (! is_array($entete) || $entete === [null]) {
                throw new RuntimeException("En-tête absent : {$chemin}");
            }

            $entete = array_map(static fn (?string $champ): string => (string) $champ, $entete);
            $absents = array_diff(self::CHAMPS, $entete);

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

                yield self::depuis(array_combine($entete, array_map(static fn (?string $valeur): string => (string) $valeur, $valeurs)));
            }

            // `fgetcsv()` rend aussi `false` sur une lecture coupée : seule la fin du flux est une fin de fichier.
            if (! feof($flux)) {
                throw new RuntimeException("Lecture interrompue avant la fin : {$chemin}");
            }
        } finally {
            fclose($flux);
        }
    }

    private static function date(mixed $valeur): ?CarbonImmutable
    {
        // Une date, ou un horodatage ISO dont seul le jour compte.
        if (! is_string($valeur) || preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[T ].*)?$/', $valeur, $parties) !== 1) {
            return null;
        }

        [, $annee, $mois, $jour] = array_map(intval(...), $parties);

        return checkdate($mois, $jour, $annee) ? CarbonImmutable::create($annee, $mois, $jour) : null;
    }

    private static function montant(mixed $valeur): ?int
    {
        return match (true) {
            is_int($valeur) => $valeur,
            is_string($valeur) && preg_match('/^-?\d+$/', $valeur) === 1 => (int) $valeur,
            default => null,
        };
    }
}
