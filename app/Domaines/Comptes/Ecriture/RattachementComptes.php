<?php

namespace App\Domaines\Comptes\Ecriture;

use App\Models\DepotComptes;
use App\Models\FinancialData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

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
     * au même lot. `enCollision()` les compte.
     *
     * @return int le nombre d'exercices rattachés
     */
    public static function exercices(string $siren, int $entrepriseId): int
    {
        $prises = self::clotures($entrepriseId);

        return FinancialData::query()
            ->where('siren', $siren)
            ->whereNull('company_id')
            ->where(fn (Builder $requete): Builder => $requete->whereNull('fiscal_year_end')->orWhereNotIn('fiscal_year_end', $prises))
            ->update(['company_id' => $entrepriseId]);
    }

    /**
     * @return int le nombre d'exercices que `exercices()` laisse sans entreprise faute de clôture libre
     */
    public static function enCollision(string $siren, int $entrepriseId): int
    {
        return FinancialData::query()
            ->where('siren', $siren)
            ->whereNull('company_id')
            ->whereIn('fiscal_year_end', self::clotures($entrepriseId))
            ->count();
    }

    /**
     * @return int le nombre de dépôts rattachés
     */
    public static function depots(string $siren, int $entrepriseId): int
    {
        return DepotComptes::query()->where('siren', $siren)->whereNull('company_id')->update(['company_id' => $entrepriseId]);
    }

    /**
     * Lues à part : MySQL refuse une sous-requête sur la table qu'un `UPDATE` modifie.
     *
     * @return Collection<int, string>
     */
    private static function clotures(int $entrepriseId): Collection
    {
        return FinancialData::query()
            ->where('company_id', $entrepriseId)
            ->whereNotNull('fiscal_year_end')
            ->pluck('fiscal_year_end')
            ->map(static fn ($cloture): string => $cloture->toDateString());
    }
}
