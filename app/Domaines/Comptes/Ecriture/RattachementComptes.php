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
     * @return int le nombre d'exercices rattachés
     */
    public static function exercices(string $siren, int $entrepriseId): int
    {
        return FinancialData::query()->where('siren', $siren)->whereNull('company_id')->update(['company_id' => $entrepriseId]);
    }

    /**
     * @return int le nombre de dépôts rattachés
     */
    public static function depots(string $siren, int $entrepriseId): int
    {
        return DepotComptes::query()->where('siren', $siren)->whereNull('company_id')->update(['company_id' => $entrepriseId]);
    }
}
