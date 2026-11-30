<?php

namespace App\Domaines\Comptes\Regles;

use App\Models\FinancialData;
use Carbon\CarbonInterface;

/**
 * Quelle ligne de `financial_data` reçoit l'exercice d'une clôture, pour tout écrivain du domaine
 * (R38, ADR-015) : une ligne par SIREN et par année, la clôture la plus tardive gardée, quelle que
 * soit la source de la ligne déjà écrite.
 *
 * - La ligne de même clôture d'abord : l'ancien code a pu écrire deux exercices sous une année.
 * - Sinon la ligne de l'année : plus tardive, elle tient l'année et l'exercice n'est pas écrit ;
 *   plus ancienne ou sans clôture, elle est reprise et prend la nouvelle clôture.
 * - Sinon aucune : l'exercice crée sa ligne.
 */
final class ExerciceDeLAnnee
{
    private function __construct(
        public readonly ?FinancialData $ligne,
        public readonly bool $tenueParUnePlusTardive,
    ) {}

    /**
     * @param  iterable<FinancialData>  $lignes  les lignes du SIREN, dans l'ordre de préférence : à clôture égale, la première gardée
     */
    public static function pour(iterable $lignes, CarbonInterface $cloture): self
    {
        $date = $cloture->toDateString();
        $deLAnnee = null;

        foreach ($lignes as $ligne) {
            if ($ligne->fiscal_year_end?->toDateString() === $date) {
                return new self($ligne, false);
            }

            if (self::annee($ligne) === $cloture->year && ($deLAnnee === null || self::plusTardive($ligne, $deLAnnee))) {
                $deLAnnee = $ligne;
            }
        }

        if ($deLAnnee?->fiscal_year_end?->greaterThan($cloture)) {
            return new self(null, true);
        }

        return new self($deLAnnee, false);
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
