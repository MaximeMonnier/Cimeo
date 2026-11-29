<?php

namespace App\Domaines\Comptes\Regles;

use App\Domaines\Procedures\Regles\LectureAnnonce;
use Illuminate\Support\Str;

/**
 * Une annonce de dépôt des comptes du BODACC (famille `dpc`, ADR-015), lue sur les champs de
 * l'API opendatasoft : `id` (numéro de l'annonce), `registre` (le SIREN, lu comme pour les
 * procédures), `dateparution` et `depot`, objet JSON écrit en chaîne dont les trois clés sont
 * celles du schéma « Bodacc_Bilan_Redif_V04 » de la DILA
 * (`https://echanges.dila.gouv.fr/OPENDATA/BODACC/Modele/C_DPC/`, lu le 2026-11-29) : `dateCloture`,
 * `typeDepot` (comptes annuels, consolidés, ou les deux) et `descriptif`, dont le schéma donne pour
 * exemple la déclaration de confidentialité de l'article L. 232-25 du code de commerce.
 */
final readonly class DepotComptes
{
    public const FAMILLE = 'dpc';

    /** Longueur de `depots_comptes.annonce_id`. */
    private const LONGUEUR_IDENTIFIANT = 20;

    /** Longueur de `depots_comptes.type_depot` et `confidentialite` (`string` par défaut). */
    private const LONGUEUR_TEXTE = 255;

    public function __construct(
        public string $annonceId,
        public string $siren,
        public ?string $dateCloture,
        public ?string $typeDepot,
        public ?string $confidentialite,
        public ?string $dateParution,
    ) {}

    /**
     * Le SIREN du déposant : celui du registre, lu comme pour une procédure (`LectureAnnonce::siren()`,
     * écrit une fois).
     *
     * @param  array<string, mixed>  $champs
     * @return string|null null : personne non inscrite ; non validé, `Rattachement::valider()` s'en charge
     */
    public static function siren(array $champs): ?string
    {
        return LectureAnnonce::siren($champs);
    }

    /**
     * @param  array<string, mixed>  $champs  les champs d'une annonce de la famille `dpc`
     * @param  string  $siren  celui de `siren()`, validé par l'appelant
     * @return self|null null : annonce sans numéro lisible, qu'aucune clé unique ne peut ranger
     */
    public static function depuis(array $champs, string $siren): ?self
    {
        $identifiant = $champs['id'] ?? null;

        if (! is_string($identifiant) || $identifiant === '' || strlen($identifiant) > self::LONGUEUR_IDENTIFIANT) {
            return null;
        }

        $depot = self::objet($champs['depot'] ?? null);

        return new self(
            annonceId: $identifiant,
            siren: $siren,
            dateCloture: self::date($depot['dateCloture'] ?? null),
            typeDepot: self::texte($depot['typeDepot'] ?? null),
            confidentialite: self::texte($depot['descriptif'] ?? null),
            dateParution: self::date($champs['dateparution'] ?? null),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function objet(mixed $valeur): array
    {
        $objet = is_string($valeur) ? json_decode($valeur, true) : $valeur;

        return is_array($objet) ? $objet : [];
    }

    private static function texte(mixed $valeur): ?string
    {
        $texte = is_string($valeur) ? trim($valeur) : '';

        return $texte === '' ? null : Str::limit($texte, self::LONGUEUR_TEXTE, '');
    }

    /**
     * @return string|null `Y-m-d` ; null : date absente ou illisible. Le BODACC écrit `2023-12-31`, la
     *                     date de clôture de l'audit se lisait ainsi (`database/audit/essais-sources-entreprise.php`) ;
     *                     `31/12/2023`, forme des fichiers XML de la DILA, est lue de même.
     */
    private static function date(mixed $valeur): ?string
    {
        if (! is_string($valeur)) {
            return null;
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $valeur, $parties) === 1) {
            [, $annee, $mois, $jour] = $parties;
        } elseif (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $valeur, $parties) === 1) {
            [, $jour, $mois, $annee] = $parties;
        } else {
            return null;
        }

        return checkdate((int) $mois, (int) $jour, (int) $annee) ? "{$annee}-{$mois}-{$jour}" : null;
    }
}
