<?php

namespace App\Domaines\Comptes\Regles;

use Carbon\CarbonImmutable;

/**
 * Une ligne du jeu « Ratios financiers des entreprises (BCE / INPI) » de data.economie.gouv.fr :
 * un exercice d'un SIREN, d'un type de bilan. Les noms des champs sont ceux du catalogue du jeu
 * (`https://data.economie.gouv.fr/api/explore/v2.1/catalog/datasets/ratios_inpi_bce`, lus le
 * 2026-11-29), les mêmes dans l'export CSV et dans l'API des enregistrements.
 *
 * Seul le compte de résultat est lu (ADR-015) : chiffre d'affaires, excédent brut d'exploitation
 * (EBE) et résultat net. Les ratios d'endettement restent au lot 8.
 */
final readonly class LigneRatios implements ExerciceLu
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
     * (article L. 232-25 du code de commerce), tout en publiant le plus souvent le résultat net du
     * bilan. Un résultat net à `0` y vaut donc « retiré » : 11,9 % des lignes « Partiellement
     * confidentiel » le portent, contre 0,69 % des lignes publiques
     * (`database/audit/reprise-comptes-prod.txt`).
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
        $date = DateLue::jour($champs[self::DATE_CLOTURE] ?? null);

        if (! is_string($siren) || preg_match('/^\d{9}$/', $siren) !== 1 || $date === null) {
            return null;
        }

        $compteDeResultatPublie = ($champs[self::CONFIDENTIALITE] ?? null) === self::CONFIDENTIALITE_PUBLIQUE;
        $resultatNet = self::montant($champs[self::RESULTAT_NET] ?? null);

        return new self(
            siren: $siren,
            dateCloture: $date,
            chiffreAffaires: $compteDeResultatPublie ? self::montant($champs[self::CHIFFRE_D_AFFAIRES] ?? null) : null,
            ebe: $compteDeResultatPublie ? self::montant($champs[self::EBE] ?? null) : null,
            resultatNet: $compteDeResultatPublie || $resultatNet !== 0 ? $resultatNet : null,
            consolide: ($champs[self::TYPE_BILAN] ?? null) === self::TYPE_CONSOLIDE,
        );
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
