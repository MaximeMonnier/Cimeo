<?php

namespace App\Domaines\Comptes\Ecriture;

use App\Domaines\Commun\Provenance\Provenance;
use App\Domaines\Comptes\Regles\ExerciceDeLAnnee;
use App\Domaines\Comptes\Regles\MontantsLus;
use App\Models\ComptePdf;
use App\Models\FinancialData;
use Carbon\CarbonInterface;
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
     * La ligne de l'année se choisit par `ExerciceDeLAnnee` (R38) : une clôture plus tardive déjà
     * écrite tient l'année, et le bilan n'écrit rien ; une ligne plus ancienne est reprise et prend
     * la clôture du bilan, après avoir perdu tous les montants de l'autre exercice, de toute source
     * (`ExercicesDesSirens::changerDeCloture()`) ; aucune ligne : l'exercice est créé. `source` suit
     * l'ADR-015 (`ExercicesDesSirens::source()`).
     *
     * @return int|null le nombre de montants posés ; null : l'année est tenue par une clôture plus tardive
     */
    public static function ecrire(ComptePdf $pdf, MontantsLus $montants, CarbonInterface $le): ?int
    {
        $cloture = $pdf->date_cloture;

        if ($cloture === null) {
            return null;
        }

        $lignes = self::lignes($pdf);
        $choix = ExerciceDeLAnnee::pour($lignes, $cloture);

        if ($choix->tenueParUnePlusTardive) {
            return null;
        }

        if ($choix->ligne === null) {
            // Relue : `Provenance` exige que la ligne porte toutes ses colonnes, celles de complément comprises.
            $exercice = FinancialData::query()->create([
                'siren' => $pdf->siren,
                'company_id' => $pdf->company_id,
                'fiscal_year' => $cloture->year,
                'fiscal_year_end' => $cloture->toDateString(),
                'source' => self::SOURCE,
            ])->refresh();
        } else {
            $exercice = $choix->ligne;

            if ($choix->changeDeCloture($cloture)) {
                ExercicesDesSirens::changerDeCloture($exercice, $cloture);
            }

            // Une ligne que l'ancien code a écrite sans SIREN ou sans entreprise reçoit ceux du bilan.
            $exercice->siren ??= $pdf->siren;
            $exercice->company_id = ExercicesDesSirens::entreprisePermise($lignes, $exercice, $pdf->company_id, $cloture->toDateString());
        }

        $ecrits = 0;

        foreach ($montants->parColonne() as $colonne => $montant) {
            if (Provenance::completer($exercice, $colonne, $montant, self::SOURCE, $le)) {
                $ecrits++;
            }
        }

        $exercice->source = ExercicesDesSirens::source($exercice);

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

        self::retirer($ligne);
        $ligne->save();
    }

    /**
     * Vide les montants de source `pdf` de la ligne, sans l'enregistrer : son bilan est retiré.
     */
    private static function retirer(FinancialData $ligne): void
    {
        foreach (self::COLONNES as $colonne) {
            if ($ligne->getAttribute("{$colonne}_source") === self::SOURCE) {
                $ligne->setAttribute($colonne, null);
                $ligne->setAttribute("{$colonne}_source", null);
                $ligne->setAttribute("{$colonne}_maj_le", null);
            }
        }
    }

    /**
     * @return Collection<int, FinancialData>
     */
    private static function lignes(ComptePdf $pdf): Collection
    {
        return ExercicesDesSirens::lire([$pdf->siren], $pdf->company_id === null ? [] : [$pdf->siren => $pdf->company_id])[$pdf->siren];
    }
}
