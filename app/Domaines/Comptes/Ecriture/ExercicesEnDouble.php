<?php

namespace App\Domaines\Comptes\Ecriture;

use App\Domaines\Comptes\Regles\ExerciceDeLAnnee;
use App\Models\FinancialData;
use Illuminate\Database\Eloquent\Builder;

/**
 * Les lignes de `financial_data` qu'une année garde en trop (R38, #550) : l'ancien code a écrit
 * plusieurs exercices sous une même année, que les écrivains du nouveau code n'effacent qu'en
 * repassant sur l'année. Choisies par `ExerciceDeLAnnee`, comme pour les écrivains.
 */
final class ExercicesEnDouble
{
    /**
     * Les SIREN après `$dernier`, dans l'ordre, qui ont plus d'une ligne sous une même année
     * (`fiscal_year`, année de `fiscal_year_end` : ADR-015) : la reprise les parcourt par lots, sans
     * relire chaque nuit toute la table.
     *
     * @return list<string>
     */
    public static function sirensApres(?string $dernier, int $taille): array
    {
        return FinancialData::query()
            ->select('siren')
            ->distinct()
            ->when($dernier !== null, static fn (Builder $requete): Builder => $requete->where('siren', '>', $dernier))
            ->groupBy('siren', 'fiscal_year')
            // Eloquent n'exprime pas un compte dans HAVING : `COUNT(*)`, portable, écrit à la main.
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('siren')
            ->limit($taille)
            ->pluck('siren')
            ->all();
    }

    /**
     * @param  list<string>  $sirens
     * @return list<FinancialData>
     */
    public static function enTrop(array $sirens): array
    {
        $enTrop = [];

        foreach (ExercicesDesSirens::lire($sirens) as $lignes) {
            array_push($enTrop, ...ExerciceDeLAnnee::lignesEnTrop($lignes));
        }

        return $enTrop;
    }

    /**
     * @param  list<FinancialData>  $lignes
     * @return int les années touchées : une par SIREN et par année
     */
    public static function annees(array $lignes): int
    {
        return count(array_unique(array_map(
            static fn (FinancialData $ligne): string => $ligne->siren.'|'.ExerciceDeLAnnee::annee($ligne),
            $lignes,
        )));
    }

    /**
     * @param  list<FinancialData>  $lignes
     * @return int les lignes effacées
     */
    public static function effacer(array $lignes): int
    {
        if ($lignes === []) {
            return 0;
        }

        return FinancialData::query()->whereKey(array_map(static fn (FinancialData $ligne): int => $ligne->id, $lignes))->delete();
    }
}
