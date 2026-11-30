<?php

namespace App\Domaines\Comptes\Ecriture;

use App\Models\Company;
use App\Models\FinancialData;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reprise, une fois, des comptes de l'ancien code (#534, ADR-015) : ses lignes `inpi`, au faux
 * chiffre d'affaires (R35), s'effacent ; le total de l'actif et les capitaux propres qu'aucune
 * source du nouveau code n'a écrits se vident, car seul l'ancien import INPI les écrivait, décalés
 * (`audit-base.md`, fiche `financial_data`, Fiabilité (1)) ; le SIREN des lignes écrites sans lui
 * se lit sur l'entreprise.
 */
final class RepriseAnciensComptes
{
    /** Colonnes du bilan que seul l'ancien import INPI écrivait. */
    public const BILAN = ['total_assets', 'equity'];

    /**
     * Les lignes de l'ancien import INPI qu'aucune source du nouveau code n'a reprises : une ligne
     * reprise change de `source` (`ExercicesDesSirens::source()`).
     *
     * @return Builder<FinancialData>
     */
    public static function lignesInpi(): Builder
    {
        return FinancialData::query()->where('source', 'inpi');
    }

    /**
     * Les lignes, hors `inpi`, dont la colonne du bilan vient de l'ancien code : sans source.
     *
     * @return Builder<FinancialData>
     */
    public static function bilansAnciens(string $colonne): Builder
    {
        return FinancialData::query()
            ->where(fn (Builder $horsInpi): Builder => $horsInpi->whereNull('source')->orWhere('source', '<>', 'inpi'))
            ->whereNotNull($colonne)
            ->whereNull("{$colonne}_source");
    }

    /**
     * @return Builder<FinancialData>
     */
    public static function sansSiren(): Builder
    {
        return FinancialData::query()
            ->whereNull('siren')
            ->whereIn('company_id', Company::withTrashed()->select('id')->where('siren', '<>', ''));
    }

    /**
     * Par lots, pour borner chaque verrou.
     *
     * @return int les lignes effacées
     */
    public static function effacerLignesInpi(int $taille): int
    {
        $effacees = 0;

        do {
            $ids = self::lignesInpi()->orderBy('id')->limit($taille)->pluck('id');
            $effacees += FinancialData::query()->whereKey($ids)->delete();
        } while ($ids->count() === $taille);

        return $effacees;
    }

    /**
     * @return int les valeurs vidées, colonne par colonne
     */
    public static function viderBilansAnciens(): int
    {
        $videes = 0;

        foreach (self::BILAN as $colonne) {
            $videes += self::bilansAnciens($colonne)->update([$colonne => null]);
        }

        return $videes;
    }

    /**
     * Une seule requête : le SIREN est lu sur l'entreprise par une sous-requête corrélée, que
     * MySQL et PostgreSQL (ADR-009) acceptent dans un UPDATE.
     *
     * @return int les lignes qui ont reçu leur SIREN
     */
    public static function remplirSiren(): int
    {
        return self::sansSiren()->update([
            'siren' => Company::withTrashed()->select('siren')->whereColumn('companies.id', 'financial_data.company_id'),
        ]);
    }
}
