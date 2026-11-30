<?php

namespace App\Domaines\Comptes\Ecriture;

use App\Models\Company;
use App\Models\FinancialData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;

/**
 * Reprise, une fois, des comptes de l'ancien code (#534, ADR-015) : ses lignes `inpi`, au faux
 * chiffre d'affaires (R35), s'effacent ; le total de l'actif et les capitaux propres qu'aucune
 * source du nouveau code n'a écrits (ni le groupe `bilan`, ni le complément `pdf`) se vident, car
 * seul l'ancien import INPI les écrivait, décalés (`audit-base.md`, fiche `financial_data`,
 * Fiabilité (1)) ; une ligne écrite sans SIREN dont l'exercice est repris sous le SIREN de
 * l'entreprise par le nouveau code s'efface ; les autres lignes sans SIREN le lisent sur l'entreprise.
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
     * Les lignes, hors `inpi`, dont la colonne du bilan vient de l'ancien code : sans source du
     * groupe `bilan` (stock du RNE, #535) ni du complément (`{colonne}_source`, PDF).
     *
     * @return Builder<FinancialData>
     */
    public static function bilansAnciens(string $colonne): Builder
    {
        return FinancialData::query()
            ->where(fn (Builder $horsInpi): Builder => $horsInpi->whereNull('source')->orWhere('source', '<>', 'inpi'))
            ->whereNotNull($colonne)
            ->whereNull('bilan_source')
            ->whereNull("{$colonne}_source");
    }

    /**
     * Les lignes écrites sans SIREN, dont l'entreprise en a un et dont la clôture n'est pas déjà
     * prise sous ce SIREN : lui donner le SIREN violerait l'index unique (siren, clôture), comme le
     * garde `ExercicesDesSirens::lire()`.
     *
     * @return Builder<FinancialData>
     */
    public static function sansSiren(): Builder
    {
        return self::sansSirenDEntreprise()->whereNotExists(self::clotureDejaPrise());
    }

    /**
     * Les lignes sans SIREN dont l'exercice est déjà repris sous le SIREN de l'entreprise, par une
     * ligne du nouveau code : doublons de l'ancien code, qu'elle efface. Elles ne portent que des
     * valeurs de l'ancien code ; la ligne du nouveau code reçoit l'entreprise au rattachement suivant.
     *
     * @return Builder<FinancialData>
     */
    public static function doublonsSansSiren(): Builder
    {
        return self::sansSirenDEntreprise()->whereExists(self::clotureDejaPrise());
    }

    /**
     * Hors lignes `inpi`, que la reprise efface avant.
     *
     * @return Builder<FinancialData>
     */
    private static function sansSirenDEntreprise(): Builder
    {
        return FinancialData::query()
            ->whereNull('siren')
            ->where(fn (Builder $horsInpi): Builder => $horsInpi->whereNull('source')->orWhere('source', '<>', 'inpi'))
            ->whereIn('company_id', Company::withTrashed()->select('id')->where('siren', '<>', ''));
    }

    private static function clotureDejaPrise(): QueryBuilder
    {
        return FinancialData::query()
            ->from('financial_data', 'prise')
            ->join('companies', 'companies.siren', '=', 'prise.siren')
            ->whereColumn('companies.id', 'financial_data.company_id')
            ->whereColumn('prise.fiscal_year_end', 'financial_data.fiscal_year_end')
            ->select('prise.id')
            ->toBase();
    }

    /**
     * @return int les lignes effacées
     */
    public static function effacerLignesInpi(int $taille): int
    {
        return self::effacer(self::lignesInpi(), $taille);
    }

    /**
     * @return int les lignes effacées
     */
    public static function effacerDoublonsSansSiren(int $taille): int
    {
        return self::effacer(self::doublonsSansSiren(), $taille);
    }

    /**
     * Par lots, pour borner chaque verrou.
     *
     * @param  Builder<FinancialData>  $lignes
     */
    private static function effacer(Builder $lignes, int $taille): int
    {
        $effacees = 0;

        do {
            $ids = (clone $lignes)->orderBy('id')->limit($taille)->pluck('id');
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
     * Par lots, lus puis écrits par SIREN : MySQL refuse un UPDATE dont la sous-requête relit la
     * table écrite, ce qu'exige la garde de l'index unique.
     *
     * @return int les lignes qui ont reçu leur SIREN
     */
    public static function remplirSiren(int $taille): int
    {
        $remplies = 0;

        do {
            /** @var Collection<int, FinancialData> $lignes */
            $lignes = self::sansSiren()
                ->select('id')
                ->addSelect(['siren_entreprise' => Company::withTrashed()->select('siren')->whereColumn('companies.id', 'financial_data.company_id')])
                ->orderBy('id')
                ->limit($taille)
                ->get();

            foreach ($lignes->groupBy('siren_entreprise') as $siren => $duSiren) {
                $remplies += FinancialData::query()->whereKey($duSiren->modelKeys())->update(['siren' => (string) $siren]);
            }
        } while ($lignes->count() === $taille);

        return $remplies;
    }
}
