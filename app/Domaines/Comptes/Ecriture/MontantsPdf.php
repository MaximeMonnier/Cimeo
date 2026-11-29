<?php

namespace App\Domaines\Comptes\Ecriture;

use App\Domaines\Commun\Provenance\Provenance;
use App\Domaines\Comptes\Regles\MontantsLus;
use App\Models\ComptePdf;
use App\Models\FinancialData;
use Carbon\CarbonInterface;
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
     * Complète l'exercice de la clôture du bilan, valeur vide seulement (ADR-011, « Source et date »).
     * L'exercice que `financial_data` ne connaît pas encore est créé, sous la règle d'un exercice par
     * année : une autre clôture de la même année déjà écrite par une autre source tient l'année, et
     * ses montants, ceux d'un autre exercice, ne se mélangent pas à ceux du PDF.
     *
     * @return int|null le nombre de montants posés ; null : l'année est tenue par une autre clôture
     */
    public static function ecrire(ComptePdf $pdf, MontantsLus $montants, CarbonInterface $le): ?int
    {
        $cloture = $pdf->date_cloture;
        $lignes = self::lignes($pdf);
        $exercice = $lignes->first(static fn (FinancialData $ligne): bool => $ligne->fiscal_year_end?->toDateString() === $cloture?->toDateString());

        if ($exercice === null) {
            if ($cloture === null || $lignes->contains(static fn (FinancialData $ligne): bool => ($ligne->fiscal_year_end?->year ?? $ligne->fiscal_year) === $cloture->year)) {
                return null;
            }

            // Relue : `Provenance` exige que la ligne porte toutes ses colonnes, celles de complément comprises.
            $exercice = FinancialData::query()->create([
                'siren' => $pdf->siren,
                'company_id' => $pdf->company_id,
                'fiscal_year' => $cloture->year,
                'fiscal_year_end' => $cloture->toDateString(),
                'source' => self::SOURCE,
            ])->refresh();
        } else {
            // Une ligne que l'ancien code a écrite sans SIREN ou sans entreprise reçoit ceux du bilan,
            // sauf si l'entreprise a déjà cette clôture sur une autre ligne : l'index unique
            // (company_id, fiscal_year_end) refuserait l'écriture (même règle que `CompteResultat`).
            $exercice->siren ??= $pdf->siren;

            if ($pdf->company_id !== null && ! $lignes->contains(static fn (FinancialData $ligne): bool => $ligne->id !== $exercice->id
                && $ligne->company_id === $pdf->company_id
                && $ligne->fiscal_year_end?->toDateString() === $cloture?->toDateString())) {
                $exercice->company_id ??= $pdf->company_id;
            }
        }

        $ecrits = 0;

        foreach ($montants->parColonne() as $colonne => $montant) {
            if (Provenance::completer($exercice, $colonne, $montant, self::SOURCE, $le)) {
                $ecrits++;
            }
        }

        if ($exercice->isDirty()) {
            $exercice->save();
        }

        return $ecrits;
    }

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
