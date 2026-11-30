<?php

namespace App\Domaines\Comptes\Ecriture;

use App\Domaines\Commun\Provenance\Provenance;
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
     * Une ligne par SIREN et par année (`ExercicesDesSirens::ecrireParAnnee()`).
     *
     * @param  array<string, LigneRatios>  $exercices  retenus (`ExerciceRetenu::retenir()`), tous de SIREN du périmètre suivi
     * @param  array<int|string, int>  $entreprises  id de l'entreprise, par SIREN (`Rattachement::correspondances()`)
     * @return int le nombre d'exercices écrits
     */
    public static function ecrire(array $exercices, array $entreprises, CarbonInterface $le): int
    {
        return ExercicesDesSirens::ecrireParAnnee($exercices, $entreprises, static function (FinancialData $ligne, LigneRatios $exercice) use ($le): void {
            $ligne->source = self::SOURCE;

            Provenance::ecrire($ligne, 'compte_resultat', [
                'revenue' => $exercice->chiffreAffaires,
                'profit' => $exercice->resultatNet,
                'ebitda' => $exercice->ebe,
            ], self::SOURCE, $le);
        });
    }
}
