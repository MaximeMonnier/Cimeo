<?php

namespace App\Domaines\Comptes\Ecriture;

use App\Models\ComptePdf;
use App\Models\FinancialData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Seul code du domaine qui écrit les montants lus dans un PDF de `financial_data` (règle 1 de
 * l'ADR-010) : complément `pdf` des colonnes `revenue`, `profit`, `total_assets` et `equity`.
 */
final class MontantsPdf
{
    public const SOURCE = 'pdf';

    public const COLONNES = ['revenue', 'profit', 'total_assets', 'equity'];

    /**
     * Vide les montants que ce PDF a écrits : ceux de l'exercice de sa clôture dont la source est
     * `pdf`. Un montant d'une autre source reste.
     */
    public static function vider(ComptePdf $pdf): void
    {
        $ligne = self::lignes($pdf)
            ->first(static fn (FinancialData $exercice): bool => $exercice->fiscal_year_end?->toDateString() === $pdf->date_cloture?->toDateString());

        if ($ligne === null) {
            return;
        }

        foreach (self::COLONNES as $colonne) {
            if ($ligne->getAttribute("{$colonne}_source") === self::SOURCE) {
                $ligne->setAttribute($colonne, null);
                $ligne->setAttribute("{$colonne}_source", null);
                $ligne->setAttribute("{$colonne}_maj_le", null);
            }
        }

        $ligne->save();
    }

    /**
     * Les exercices de l'entreprise, par son SIREN ou, pour une ligne que l'ancien code a écrite sans
     * SIREN, par son identifiant ; ceux qui ont un SIREN d'abord.
     *
     * @return Collection<int, FinancialData>
     */
    private static function lignes(ComptePdf $pdf): Collection
    {
        return FinancialData::query()
            ->where(fn (Builder $requete): Builder => $requete
                ->where('siren', $pdf->siren)
                ->when($pdf->company_id !== null, fn (Builder $suite): Builder => $suite->orWhere('company_id', $pdf->company_id)))
            ->orderBy('id')
            ->get()
            // Tri en PHP, stable : l'ordre de `id` reste entre deux lignes de même rang.
            ->sortBy(static fn (FinancialData $exercice): int => $exercice->siren === null ? 1 : 0)
            ->values();
    }
}
