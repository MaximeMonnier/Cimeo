<?php

namespace App\Domaines\Comptes\Ecriture;

use App\Models\DepotComptes;
use App\Models\FinancialData;
use Illuminate\Database\Eloquent\Builder;

/**
 * Rend à l'entreprise d'un SIREN les comptes et les dépôts écrits avant qu'elle existe (règle 1 de
 * l'ADR-010, ADR-015) : `company_id` s'écrit ici, dans le domaine qui possède la colonne.
 */
final class RattachementComptes
{
    /**
     * Un exercice dont la clôture existe déjà chez l'entreprise n'est pas rattaché : l'ancien code,
     * qui écrit encore sans SIREN jusqu'à son retrait (#536), a pu écrire cet exercice pour elle, et
     * l'index unique `(company_id, fiscal_year_end)` refuserait le rattachement, à chaque nuit,
     * au même lot. `ExercicesDesSirens::entreprisePermise()` porte la même règle pour une ligne que
     * `CompteResultat` ou `MontantsPdf` écrit ; elle est écrite ici en une requête par lot.
     *
     * @param  array<int|string, int>  $entreprises  id de l'entreprise, par SIREN valide (`Rattachement::correspondances()`, clé relue par `(string)`)
     * @return array{0: int, 1: list<int>} le nombre d'exercices rattachés, puis l'id de ceux que ces
     *                                     SIREN gardent sans entreprise faute de clôture libre
     */
    public static function exercices(array $entreprises): array
    {
        $prises = self::clotures(array_values($entreprises));
        $rattaches = 0;

        foreach ($entreprises as $siren => $entrepriseId) {
            $rattaches += FinancialData::query()
                ->where('siren', (string) $siren)
                ->whereNull('company_id')
                ->where(fn (Builder $requete): Builder => $requete
                    ->whereNull('fiscal_year_end')
                    ->orWhereNotIn('fiscal_year_end', $prises[$entrepriseId] ?? []))
                ->update(['company_id' => $entrepriseId]);
        }

        $restants = FinancialData::query()
            ->whereIn('siren', array_map(strval(...), array_keys($entreprises)))
            ->whereNull('company_id')
            ->pluck('id')
            ->all();

        return [$rattaches, $restants];
    }

    /**
     * @return int le nombre de dépôts rattachés
     */
    public static function depots(string $siren, int $entrepriseId): int
    {
        return DepotComptes::query()->where('siren', $siren)->whereNull('company_id')->update(['company_id' => $entrepriseId]);
    }

    /**
     * Les clôtures de chaque entreprise, lues à part : MySQL refuse une sous-requête sur la table
     * qu'un `UPDATE` modifie.
     *
     * @param  list<int>  $entreprises
     * @return array<int, list<string>> les clôtures `Y-m-d`, par id d'entreprise
     */
    private static function clotures(array $entreprises): array
    {
        $clotures = [];

        $lignes = FinancialData::query()
            ->select(['id', 'company_id', 'fiscal_year_end'])
            ->whereIn('company_id', $entreprises)
            ->whereNotNull('fiscal_year_end')
            ->get();

        foreach ($lignes as $ligne) {
            $clotures[(int) $ligne->company_id][] = $ligne->fiscal_year_end->toDateString();
        }

        return $clotures;
    }
}
