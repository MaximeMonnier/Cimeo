<?php

namespace App\Domaines\Comptes\Regles;

use App\Models\FinancialData;
use Carbon\CarbonInterface;

/**
 * Quelle ligne de `financial_data` tient l'année d'une clôture, pour tout écrivain du domaine et pour
 * la reprise des exercices en double (R38, ADR-015) : une ligne par SIREN et par année, celle de la
 * clôture la plus tardive, quelle que soit sa source. Une ligne sans clôture passe après toute ligne
 * datée ; entre lignes sans clôture, la première gardée.
 *
 * - La ligne retenue de l'année est plus tardive que la clôture : elle tient l'année, l'exercice
 *   n'est pas écrit.
 * - Sinon elle reçoit l'exercice : de même clôture, elle est complétée ; plus ancienne ou sans
 *   clôture, elle est reprise et prend la nouvelle clôture.
 * - Aucune ligne : l'exercice crée sa ligne.
 *
 * Les autres lignes de l'année, écrites par l'ancien code, sont en trop (`enTrop`) : l'écrivain les
 * efface (#550).
 */
final class ExerciceDeLAnnee
{
    /**
     * @param  list<FinancialData>  $enTrop
     */
    private function __construct(
        public readonly ?FinancialData $ligne,
        public readonly bool $tenueParUnePlusTardive,
        public readonly array $enTrop,
    ) {}

    /**
     * @param  iterable<FinancialData>  $lignes  les lignes du SIREN, dans l'ordre de préférence : à clôture égale, la première gardée
     */
    public static function pour(iterable $lignes, CarbonInterface $cloture): self
    {
        $deLAnnee = self::deLAnnee($lignes, $cloture->year);
        $retenue = self::retenue($deLAnnee);
        $enTrop = array_values(array_filter($deLAnnee, static fn (FinancialData $ligne): bool => $ligne !== $retenue));

        if ($retenue?->fiscal_year_end?->greaterThan($cloture)) {
            return new self(null, true, $enTrop);
        }

        return new self($retenue, false, $enTrop);
    }

    /**
     * Les lignes de chaque année que la ligne retenue de l'année laisse en trop.
     *
     * @param  iterable<FinancialData>  $lignes  les lignes d'un SIREN, dans l'ordre de préférence
     * @return list<FinancialData>
     */
    public static function lignesEnTrop(iterable $lignes): array
    {
        $parAnnee = [];

        foreach ($lignes as $ligne) {
            $annee = self::annee($ligne);

            if ($annee !== null) {
                $parAnnee[$annee][] = $ligne;
            }
        }

        $enTrop = [];

        foreach ($parAnnee as $deLAnnee) {
            $retenue = self::retenue($deLAnnee);

            foreach ($deLAnnee as $ligne) {
                if ($ligne !== $retenue) {
                    $enTrop[] = $ligne;
                }
            }
        }

        return $enTrop;
    }

    /**
     * Vrai si la ligne retenue doit changer de clôture : ses montants sont ceux d'un autre exercice.
     */
    public function changeDeCloture(CarbonInterface $cloture): bool
    {
        return $this->ligne !== null && $this->ligne->fiscal_year_end?->toDateString() !== $cloture->toDateString();
    }

    public static function annee(FinancialData $ligne): ?int
    {
        return $ligne->fiscal_year_end?->year ?? $ligne->fiscal_year;
    }

    /**
     * @param  iterable<FinancialData>  $lignes
     * @return list<FinancialData>
     */
    private static function deLAnnee(iterable $lignes, int $annee): array
    {
        $deLAnnee = [];

        foreach ($lignes as $ligne) {
            if (self::annee($ligne) === $annee) {
                $deLAnnee[] = $ligne;
            }
        }

        return $deLAnnee;
    }

    /**
     * @param  list<FinancialData>  $deLAnnee
     */
    private static function retenue(array $deLAnnee): ?FinancialData
    {
        $retenue = null;

        foreach ($deLAnnee as $ligne) {
            if ($retenue === null || self::plusTardive($ligne, $retenue)) {
                $retenue = $ligne;
            }
        }

        return $retenue;
    }

    /**
     * Une ligne sans clôture passe après toute ligne datée.
     */
    private static function plusTardive(FinancialData $ligne, FinancialData $autre): bool
    {
        if ($ligne->fiscal_year_end === null) {
            return false;
        }

        return $autre->fiscal_year_end === null || $ligne->fiscal_year_end->greaterThan($autre->fiscal_year_end);
    }
}
