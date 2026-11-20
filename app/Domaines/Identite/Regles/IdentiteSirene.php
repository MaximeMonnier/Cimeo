<?php

namespace App\Domaines\Identite\Regles;

use App\Services\NafService;
use Carbon\CarbonInterface;

/**
 * Règles de l'identité SIRENE (ADR-013), sur les variables INSEE à plat : mêmes noms dans le
 * fichier `StockUniteLegale` / `StockEtablissement` et dans l'API, que `depuisApi()` aplatit.
 *
 * Une colonne dont aucune variable n'est présente est absente du résultat : la valeur stockée
 * reste. Une variable présente mais non diffusée donne une colonne vide.
 */
final class IdentiteSirene
{
    private const DATE_MIN = '1900-01-02';

    /** Fuseau des dates de l'INSEE ; l'app tourne en UTC. */
    private const FUSEAU = 'Europe/Paris';

    private const NOMENCLATURE_LIBELLES = 'NAFRev2';

    private const VARIABLES_NOM = ['denominationUniteLegale', 'prenomUsuelUniteLegale', 'nomUsageUniteLegale', 'nomUniteLegale'];

    private const VARIABLES_ADRESSE = [
        'complementAdresseEtablissement',
        'numeroVoieEtablissement',
        'indiceRepetitionEtablissement',
        'typeVoieEtablissement',
        'libelleVoieEtablissement',
    ];

    /** Colonnes reprises telles quelles, par variable. */
    private const COLONNES_SIMPLES = [
        'legal_form' => 'categorieJuridiqueUniteLegale',
        'category' => 'categorieEntreprise',
        'naf_nomenclature' => 'nomenclatureActivitePrincipaleUniteLegale',
        'diffusion' => 'statutDiffusionUniteLegale',
        'postal_code' => 'codePostalEtablissement',
        'city' => 'libelleCommuneEtablissement',
        'code_commune' => 'codeCommuneEtablissement',
    ];

    private const ETATS = ['A' => 'active', 'C' => 'closed'];

    /**
     * Variables de l'unité légale, puis de sa période en cours, puis de l'adresse de son siège.
     *
     * @param  array<string, mixed>  $uniteLegale  corps `uniteLegale` de `/siren`
     * @param  array<string, mixed>|null  $etablissement  corps `etablissement` de `/siret` du siège
     * @return array<string, mixed>
     */
    public static function depuisApi(array $uniteLegale, ?array $etablissement): array
    {
        return array_merge(
            self::scalaires($uniteLegale),
            self::scalaires($uniteLegale['periodesUniteLegale'][0] ?? []),
            self::scalaires($etablissement['adresseEtablissement'] ?? []),
        );
    }

    /**
     * @param  array<string, mixed>  $variables  variables INSEE à plat
     * @param  CarbonInterface  $le  jour de l'écriture : une date de création postérieure est vide
     * @return array<string, string|null> colonnes de `companies`
     */
    public static function colonnes(array $variables, CarbonInterface $le): array
    {
        $colonnes = [];
        $lire = static fn (string $variable): ?string => ValeurDiffusee::lire($variables[$variable] ?? null);
        $presente = static fn (string ...$noms): bool => array_intersect($noms, array_keys($variables)) !== [];

        if ($presente(...self::VARIABLES_NOM)) {
            $colonnes['name'] = self::nom($lire);
        }

        foreach (self::COLONNES_SIMPLES as $colonne => $variable) {
            if ($presente($variable)) {
                $colonnes[$colonne] = $lire($variable);
            }
        }

        if ($presente('dateCreationUniteLegale')) {
            $colonnes['creation_date'] = self::dateDeCreation($lire('dateCreationUniteLegale'), $le);
        }

        if ($presente('activitePrincipaleUniteLegale')) {
            $naf = app(NafService::class);
            $colonnes['naf_code'] = $naf->toCanonical($lire('activitePrincipaleUniteLegale'));
            $colonnes['ape_label'] = $colonnes['naf_code'] !== null && $lire('nomenclatureActivitePrincipaleUniteLegale') === self::NOMENCLATURE_LIBELLES
                ? $naf->getLibelle($colonnes['naf_code'])
                : null;
        }

        if ($presente('etatAdministratifUniteLegale')) {
            $etat = self::ETATS[$lire('etatAdministratifUniteLegale') ?? ''] ?? null;
            $colonnes['status'] = $etat;
            $colonnes['fermee_le'] = $etat === 'closed' ? self::date($lire('dateDebut')) : null;
        }

        if ($presente(...self::VARIABLES_ADRESSE)) {
            $colonnes['address'] = self::adresse($lire);
        }

        if ($presente('codeCommuneEtablissement', 'codePostalEtablissement')) {
            $colonnes['departement'] = Departement::de($lire('codeCommuneEtablissement'), $lire('codePostalEtablissement'));
        }

        return $colonnes;
    }

    /**
     * @param  array<array-key, mixed>  $tableau
     * @return array<string, mixed>
     */
    private static function scalaires(array $tableau): array
    {
        return array_filter(
            $tableau,
            static fn (mixed $valeur, int|string $cle): bool => is_string($cle) && ($valeur === null || is_scalar($valeur)),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * Dénomination ; sinon, pour une personne physique, prénom usuel et nom d'usage, ou de naissance.
     *
     * @param  callable(string): ?string  $lire
     */
    private static function nom(callable $lire): ?string
    {
        $denomination = $lire('denominationUniteLegale');

        if ($denomination !== null) {
            return $denomination;
        }

        $personne = implode(' ', array_filter([
            $lire('prenomUsuelUniteLegale'),
            $lire('nomUsageUniteLegale') ?? $lire('nomUniteLegale'),
        ]));

        return $personne === '' ? null : $personne;
    }

    /**
     * Complément en tête, suivi d'une virgule ; puis numéro, indice, type et libellé de voie.
     *
     * @param  callable(string): ?string  $lire
     */
    private static function adresse(callable $lire): ?string
    {
        $voie = implode(' ', array_filter([
            $lire('numeroVoieEtablissement'),
            $lire('indiceRepetitionEtablissement'),
            $lire('typeVoieEtablissement'),
            $lire('libelleVoieEtablissement'),
        ]));

        $adresse = implode(', ', array_filter([$lire('complementAdresseEtablissement'), $voie]));

        return $adresse === '' ? null : $adresse;
    }

    private static function dateDeCreation(?string $date, CarbonInterface $le): ?string
    {
        $jour = self::date($date);

        return $jour !== null && $jour >= self::DATE_MIN && $jour <= $le->copy()->setTimezone(self::FUSEAU)->toDateString() ? $jour : null;
    }

    /**
     * @return string|null la date au format AAAA-MM-JJ, si elle en est une
     */
    private static function date(?string $date): ?string
    {
        if ($date === null || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parties) !== 1) {
            return null;
        }

        return checkdate((int) $parties[2], (int) $parties[3], (int) $parties[1]) ? $date : null;
    }
}
