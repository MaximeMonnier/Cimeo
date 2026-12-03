<?php

namespace App\Support;

/**
 * Âge du dirigeant — seuils de la « zone de cession », source unique.
 *
 * ⚠️ NE PAS confondre avec le panneau « Profil d'âge des repreneurs » du Module Cessions
 *    (`CessionsRepository::getAgeDirigeants`). Celui-ci mesure l'âge des **ACHETEURS** : le SIREN
 *    d'une annonce `cession_fonds` est celui de l'acquéreur (`siren = siren_acheteur` sur 100 % des
 *    lignes). Mesuré : 41 ans de moyenne en restauration, 43 en commerce de
 *    détail — c'est l'âge auquel on ACHÈTE un fonds. S'en servir comme référence « âge de vente »
 *    inverserait le signal.
 *
 * Les seuils ci-dessous décrivent le CÉDANT, et viennent de l'ancien critère du score vendeur
 * (`AgeDirigeantCriterion`). Le poids de l'âge est celui de l'ADR-016 : aucun point dans le barème
 * (`App\Domaines\Scores\Regles\ScoreVendeur`), l'âge n'étant pas mesurable sur le passé ; il reste lu et montré.
 *
 * Deux usages :
 *   - la mesure des signaux (`Paliers`) range l'âge selon ces seuils, et l'ancien critère les consomme encore ;
 *   - la carte d'accueil s'en sert pour son filtre par tranche et pour colorer l'âge affiché
 *     (miroir front : `resources/js/lib/utils.ts` → `getAgeZone`).
 */
final class AgeDirigeant
{
    /** Approche de la zone de cession — succession à horizon 5 ans. */
    public const SEUIL_APPROCHE = 55;

    /** Entrée dans la zone de cession : c'est là que la transmission se décide. */
    public const SEUIL_ZONE = 60;

    /** Au-delà, la transmission devient tardive (départ subi plutôt que préparé). */
    public const SEUIL_TARDIF = 70;

    /**
     * Bornes de plausibilité. `company_officers.birth_date` va de 1900 à 2023 : on y trouve des
     * dates de naissance d'entreprises (personnes morales mal typées) et des saisies aberrantes.
     * Mêmes bornes que `AgeDirigeantCriterion`, qui écarte ces valeurs du scoring.
     */
    public const MIN_PLAUSIBLE = 18;

    public const MAX_PLAUSIBLE = 110;

    /** Un âge exploitable, ou null. */
    public static function plausible(?int $age): ?int
    {
        if ($age === null || $age < self::MIN_PLAUSIBLE || $age > self::MAX_PLAUSIBLE) {
            return null;
        }

        return $age;
    }

    /**
     * Âge révolu à partir d'une date de naissance (`Y-m-d` ou `Y-m`), ou null si absente,
     * illisible ou implausible.
     */
    public static function fromBirthDate(?string $birthDate): ?int
    {
        $date = trim((string) $birthDate);
        if ($date === '' || ! preg_match('/^(\d{4})-(\d{2})/', $date, $m)) {
            return null;
        }

        [$year, $month] = [(int) $m[1], (int) $m[2]];

        $age = (int) date('Y') - $year;
        // Anniversaire pas encore passé cette année → une année de moins. Le jour est ignoré :
        // `date_naissance_dirigeant` (bodacc_scan) n'a que l'année et le mois.
        if ((int) date('m') < $month) {
            $age--;
        }

        return self::plausible($age);
    }

    /**
     * Traduit une tranche d'âge en fenêtre de dates de naissance, pour filtrer en SQL.
     *
     * ⚠️ Le filtre porte sur la COLONNE, jamais sur une expression du type
     *    `YEAR(CURDATE()) - YEAR(birth_date)` : une fonction appliquée à la colonne rendrait
     *    l'index `co_company_birth_active_idx` inutilisable.
     *
     * `age >= min`  ⟺  né avant aujourd'hui − min ans
     * `age <= max`  ⟺  né APRÈS aujourd'hui − (max + 1) ans (strict : à la date pile, l'âge vaut max+1)
     *
     * @return array{0: ?string, 1: ?string} [né_au_plus_tard (<=), né_après (>), au format Y-m-d]
     */
    public static function birthDateWindow(?int $ageMin, ?int $ageMax): array
    {
        $bornBefore = $ageMin !== null
            ? date('Y-m-d', strtotime("-{$ageMin} years"))
            : null;

        $bornAfter = $ageMax !== null
            ? date('Y-m-d', strtotime('-'.($ageMax + 1).' years'))
            : null;

        return [$bornBefore, $bornAfter];
    }
}
