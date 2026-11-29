<?php

namespace App\Domaines\Comptes\Ecriture;

use App\Domaines\Commun\Provenance\Provenance;
use App\Domaines\Comptes\Regles\ExerciceRetenu;
use App\Domaines\Comptes\Regles\LigneRatios;
use App\Models\FinancialData;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Seul code du domaine qui écrit le compte de résultat de `financial_data` (règle 1 de
 * l'ADR-010) : groupe `compte_resultat` (`revenue`, `profit`, `ebitda`), source `ratios_bce_inpi`.
 */
final class CompteResultat
{
    public const SOURCE = 'ratios_bce_inpi';

    /**
     * Une ligne par SIREN et par année : celle d'un exercice de la même année, quelle que soit sa
     * source (une ligne `datainfogreffe`, ou créée par la lecture d'un PDF), est reprise par la
     * source principale, qui y met la clôture retenue (ADR-011, « Source et date »). Un exercice
     * plus ancien que celui déjà écrit par cette source n'écrit rien : un fichier lu dans un autre
     * ordre ne fait pas reculer une clôture.
     *
     * @param  array<string, LigneRatios>  $exercices  retenus (`ExerciceRetenu::retenir()`), tous de SIREN du périmètre suivi
     * @param  array<string, int>  $entreprises  id de l'entreprise, par SIREN (`Rattachement::correspondances()`)
     * @return int le nombre d'exercices écrits
     */
    public static function ecrire(array $exercices, array $entreprises, CarbonInterface $le): int
    {
        if ($exercices === []) {
            return 0;
        }

        [$parDate, $parAnnee] = self::existants($entreprises, array_values(array_unique(array_map(
            static fn (LigneRatios $exercice): string => $exercice->siren,
            $exercices,
        ))));
        $ecrits = 0;

        foreach ($exercices as $cle => $exercice) {
            $derniere = $parAnnee[$cle] ?? null;

            if ($derniere?->compte_resultat_source === self::SOURCE && $derniere->fiscal_year_end?->greaterThan($exercice->dateCloture)) {
                continue;
            }

            // La ligne de même clôture d'abord : l'ancien code a pu écrire deux exercices sous une année
            // (R38), et l'index unique (siren, clôture) refuserait de donner à l'un la clôture de l'autre.
            $ligne = $parDate[$exercice->siren.'|'.$exercice->dateCloture->toDateString()] ?? $derniere ?? new FinancialData;

            $ligne->fill([
                'siren' => $exercice->siren,
                'company_id' => $entreprises[$exercice->siren] ?? $ligne->company_id,
                'fiscal_year' => $exercice->annee(),
                'fiscal_year_end' => $exercice->dateCloture->toDateString(),
                'source' => self::SOURCE,
            ]);

            Provenance::ecrire($ligne, 'compte_resultat', [
                'revenue' => $exercice->chiffreAffaires,
                'profit' => $exercice->resultatNet,
                'ebitda' => $exercice->ebe,
            ], self::SOURCE, $le);

            $ecrits++;
        }

        return $ecrits;
    }

    /**
     * Les lignes des SIREN, par SIREN ou, pour une ligne que l'ancien code a écrite sans SIREN
     * après la migration (`siren` reste facultatif jusqu'à #536), par l'entreprise.
     *
     * @param  array<string, int>  $entreprises  id de l'entreprise, par SIREN
     * @param  list<string>  $sirens
     * @return array{0: array<string, FinancialData>, 1: array<string, FinancialData>} par clé `siren|clôture`, puis par clé `siren|année` (la clôture la plus tardive d'abord)
     */
    private static function existants(array $entreprises, array $sirens): array
    {
        $parEntreprise = array_flip($entreprises);
        $parDate = [];
        $parAnnee = [];

        $lignes = FinancialData::query()
            ->where(fn (Builder $requete): Builder => $requete
                ->whereIn('siren', $sirens)
                ->orWhereIn('company_id', array_values($entreprises)))
            ->orderBy('id')
            ->get()
            // Tri en PHP : MySQL range une clôture vide en dernier, PostgreSQL (ADR-009) en premier.
            // `sortByDesc()` garde l'ordre de `id` entre deux clôtures égales.
            ->sortByDesc(static fn (FinancialData $ligne): int => $ligne->fiscal_year_end?->getTimestamp() ?? PHP_INT_MIN);

        foreach ($lignes as $ligne) {
            $siren = $ligne->siren ?? ($parEntreprise[$ligne->company_id] ?? null);
            $annee = $ligne->fiscal_year_end?->year ?? $ligne->fiscal_year;

            if ($siren === null || $annee === null) {
                continue;
            }

            $parAnnee[ExerciceRetenu::cle((string) $siren, $annee)] ??= $ligne;

            if ($ligne->fiscal_year_end !== null) {
                $parDate[$siren.'|'.$ligne->fiscal_year_end->toDateString()] ??= $ligne;
            }
        }

        return [$parDate, $parAnnee];
    }
}
