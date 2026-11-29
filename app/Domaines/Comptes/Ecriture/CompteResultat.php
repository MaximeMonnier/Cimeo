<?php

namespace App\Domaines\Comptes\Ecriture;

use App\Domaines\Commun\Provenance\Provenance;
use App\Domaines\Comptes\Regles\ExerciceRetenu;
use App\Domaines\Comptes\Regles\LigneRatios;
use App\Models\FinancialData;
use Carbon\CarbonInterface;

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

        $existants = self::existants(array_values(array_unique(array_map(
            static fn (LigneRatios $exercice): string => $exercice->siren,
            $exercices,
        ))));
        $ecrits = 0;

        foreach ($exercices as $cle => $exercice) {
            $ligne = $existants[$cle] ?? new FinancialData;

            if ($ligne->compte_resultat_source === self::SOURCE && $ligne->fiscal_year_end?->greaterThan($exercice->dateCloture)) {
                continue;
            }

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
     * @param  list<string>  $sirens
     * @return array<string, FinancialData> par clé `siren|année`, la clôture la plus tardive d'abord
     */
    private static function existants(array $sirens): array
    {
        $existants = [];

        $lignes = FinancialData::query()
            ->whereIn('siren', $sirens)
            ->orderByDesc('fiscal_year_end')
            ->orderBy('id')
            ->get();

        foreach ($lignes as $ligne) {
            $annee = $ligne->fiscal_year_end?->year ?? $ligne->fiscal_year;

            if ($annee !== null) {
                $existants[ExerciceRetenu::cle((string) $ligne->siren, $annee)] ??= $ligne;
            }
        }

        return $existants;
    }
}
