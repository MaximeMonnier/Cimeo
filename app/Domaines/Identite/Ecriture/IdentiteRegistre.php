<?php

namespace App\Domaines\Identite\Ecriture;

use App\Domaines\Identite\Regles\IdentiteSirene;
use App\Domaines\Identite\Regles\ValeurDiffusee;
use App\Models\BodaccScan;
use App\Models\SireneEntreprise;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;

/**
 * Seul code du domaine qui écrit les colonnes SIRENE de `bodacc_scan` (règle 1 de l'ADR-010,
 * ADR-013 ; `BodaccScanService` les écrit encore jusqu'au retrait de l'ancien code, lot 5), sur
 * toutes les lignes d'un SIREN, `enriched_at` pour date. `raison_sociale` (source BODACC seule) et
 * `sirene_raw` (plus écrite) ne sont jamais touchées.
 */
final class IdentiteRegistre
{
    /** Longueur de `bodacc_scan.code_naf` (migration `2026_03_03_100002`) : un code hors format plus long ferait échouer l'écriture. */
    private const LONGUEUR_NAF = 6;

    /**
     * Une colonne dont la variable est absente garde sa valeur (ADR-013, champ absent).
     *
     * @param  array<string, mixed>  $variables  variables INSEE à plat de l'unité légale
     * @param  CarbonInterface  $le  date du fichier ou de l'appel : `enriched_at`, et borne de la date de création
     */
    public static function ecrire(string $siren, array $variables, CarbonInterface $le): void
    {
        $identite = IdentiteSirene::colonnes($variables, $le);
        $colonnes = [];

        if (array_key_exists('naf_code', $identite)) {
            $colonnes['code_naf'] = $identite['naf_code'];
        }

        if (array_key_exists('trancheEffectifsUniteLegale', $variables)) {
            $colonnes['tranche_effectif'] = ValeurDiffusee::lire($variables['trancheEffectifsUniteLegale']);
        }

        if (array_key_exists('legal_form', $identite)) {
            $colonnes['forme_juridique'] = $identite['legal_form'];
        }

        if (array_key_exists('creation_date', $identite)) {
            $colonnes['date_creation_entreprise'] = $identite['creation_date'];
        }

        self::ecrireColonnes($siren, $colonnes, $le);
    }

    /**
     * Colonnes déjà tirées du fichier par le chargement du stock, datées du fichier.
     */
    public static function ecrireDepuisStock(SireneEntreprise $stock): void
    {
        self::ecrireColonnes((string) $stock->getAttribute('siren'), [
            'code_naf' => $stock->getAttribute('code_naf'),
            'tranche_effectif' => $stock->getAttribute('tranche_effectif'),
            'forme_juridique' => $stock->getAttribute('categorie_juridique'),
            'date_creation_entreprise' => $stock->getAttribute('date_creation'),
        ], Date::parse((string) $stock->getAttribute('imported_at')));
    }

    /**
     * @param  array<string, string|null>  $colonnes
     */
    private static function ecrireColonnes(string $siren, array $colonnes, CarbonInterface $le): void
    {
        if (isset($colonnes['code_naf'])) {
            $colonnes['code_naf'] = mb_substr($colonnes['code_naf'], 0, self::LONGUEUR_NAF);
        }

        BodaccScan::query()->where('siren', $siren)->update($colonnes + ['enriched_at' => $le]);
    }
}
