<?php

namespace App\Domaines\Comptes\Ecriture;

use App\Models\DepotComptes;
use App\Models\FinancialData;

/**
 * Rend à l'entreprise d'un SIREN les comptes et les dépôts écrits avant qu'elle existe (règle 1 de
 * l'ADR-010, ADR-015) : `company_id` s'écrit ici, dans le domaine qui possède la colonne.
 */
final class RattachementComptes
{
    /**
     * @param  array<int|string, int>  $entreprises  id de l'entreprise, par SIREN valide (`Rattachement::correspondances()`, clé relue par `(string)`)
     * @return int le nombre d'exercices rattachés
     */
    public static function exercices(array $entreprises): int
    {
        $rattaches = 0;

        foreach ($entreprises as $siren => $entrepriseId) {
            $rattaches += FinancialData::query()
                ->where('siren', (string) $siren)
                ->whereNull('company_id')
                ->update(['company_id' => $entrepriseId]);
        }

        return $rattaches;
    }

    /**
     * @return int le nombre de dépôts rattachés
     */
    public static function depots(string $siren, int $entrepriseId): int
    {
        return DepotComptes::query()->where('siren', $siren)->whereNull('company_id')->update(['company_id' => $entrepriseId]);
    }
}
