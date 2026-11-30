<?php

namespace App\Domaines\Comptes\Ecriture;

use App\Domaines\Commun\Provenance\Provenance;
use App\Domaines\Comptes\Regles\ExerciceDeLAnnee;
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
     * Une ligne par SIREN et par année, choisie par `ExerciceDeLAnnee` (R38) : une ligne de la même
     * année, quelle que soit sa source (`datainfogreffe`, ancien code, PDF), est reprise par la source
     * principale si sa clôture n'est pas plus tardive (ADR-011, « Source et date ») ; plus tardive,
     * elle tient l'année et l'exercice n'écrit rien. Une ligne qui change de clôture perd tous les
     * montants de l'autre exercice (`ExercicesDesSirens::changerDeCloture()`).
     *
     * @param  array<string, LigneRatios>  $exercices  retenus (`ExerciceRetenu::retenir()`), tous de SIREN du périmètre suivi
     * @param  array<int|string, int>  $entreprises  id de l'entreprise, par SIREN (`Rattachement::correspondances()`)
     * @return int le nombre d'exercices écrits
     */
    public static function ecrire(array $exercices, array $entreprises, CarbonInterface $le): int
    {
        if ($exercices === []) {
            return 0;
        }

        $parSiren = ExercicesDesSirens::lire(array_values(array_unique(array_map(
            static fn (LigneRatios $exercice): string => $exercice->siren,
            $exercices,
        ))), $entreprises);
        $ecrits = 0;

        foreach ($exercices as $exercice) {
            $lignes = $parSiren[$exercice->siren];
            $choix = ExerciceDeLAnnee::pour($lignes, $exercice->dateCloture);

            if ($choix->tenueParUnePlusTardive) {
                continue;
            }

            $ligne = $choix->ligne ?? new FinancialData;

            if ($choix->changeDeCloture($exercice->dateCloture)) {
                ExercicesDesSirens::changerDeCloture($ligne, $exercice->dateCloture);
            }

            $cloture = $exercice->dateCloture->toDateString();

            $ligne->fill([
                'siren' => $exercice->siren,
                'company_id' => ExercicesDesSirens::entreprisePermise($lignes, $ligne, $entreprises[$exercice->siren] ?? null, $cloture),
                'fiscal_year' => $exercice->annee(),
                'fiscal_year_end' => $cloture,
                'source' => self::SOURCE,
            ]);

            Provenance::ecrire($ligne, 'compte_resultat', [
                'revenue' => $exercice->chiffreAffaires,
                'profit' => $exercice->resultatNet,
                'ebitda' => $exercice->ebe,
            ], self::SOURCE, $le);

            if ($choix->ligne === null) {
                $lignes->push($ligne);
            }

            $ecrits++;
        }

        return $ecrits;
    }
}
