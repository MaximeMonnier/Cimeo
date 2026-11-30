<?php

namespace App\Domaines\Comptes\Ecriture;

use App\Domaines\Commun\Provenance\Provenance;
use App\Domaines\Comptes\Regles\LiasseInpi;
use App\Models\FinancialData;
use Carbon\CarbonInterface;

/**
 * Seul code du domaine qui écrit le bilan de `financial_data` (règle 1 de l'ADR-010) : groupe
 * `bilan` (`total_assets`, `equity`), source `inpi_stock` ; le complément `pdf` d'une colonne
 * reste quand le stock n'a pas de montant (`Provenance::ecrire()`).
 */
final class Bilan
{
    public const SOURCE = 'inpi_stock';

    /**
     * Une ligne par SIREN et par année (`ExercicesDesSirens::ecrireParAnnee()`).
     *
     * @param  array<string, LiasseInpi>  $exercices  retenus (`ExerciceRetenu::retenir()`), tous de SIREN du périmètre suivi
     * @param  array<int|string, int>  $entreprises  id de l'entreprise, par SIREN (`Rattachement::correspondances()`)
     * @return int le nombre d'exercices écrits
     */
    public static function ecrire(array $exercices, array $entreprises, CarbonInterface $le): int
    {
        return ExercicesDesSirens::ecrireParAnnee($exercices, $entreprises, static function (FinancialData $ligne, LiasseInpi $exercice) use ($le): void {
            // `source` suit le groupe prioritaire (`ExercicesDesSirens::source()`) : le groupe `bilan` est posé d'abord.
            $ligne->bilan_source = self::SOURCE;
            $ligne->source = ExercicesDesSirens::source($ligne);

            Provenance::ecrire($ligne, 'bilan', [
                'total_assets' => $exercice->totalBilan,
                'equity' => $exercice->capitauxPropres,
            ], self::SOURCE, $le);
        });
    }
}
