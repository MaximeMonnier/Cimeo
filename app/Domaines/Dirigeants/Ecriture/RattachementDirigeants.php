<?php

namespace App\Domaines\Dirigeants\Ecriture;

use App\Models\CompanyOfficer;
use App\Models\RneEntreprise;

/**
 * Rend à l'entreprise d'un SIREN les dirigeants et le capital écrits avant qu'elle existe
 * (règle 1 de l'ADR-010, ADR-015) : `company_id` s'écrit ici, dans le domaine qui possède la colonne.
 */
final class RattachementDirigeants
{
    /**
     * @return int le nombre de mandats rattachés
     */
    public static function mandats(string $siren, int $entrepriseId): int
    {
        return CompanyOfficer::query()->where('siren', $siren)->whereNull('company_id')->update(['company_id' => $entrepriseId]);
    }

    /**
     * @return int le nombre de lignes rattachées, zéro ou une (`siren` est unique)
     */
    public static function capital(string $siren, int $entrepriseId): int
    {
        return RneEntreprise::query()->where('siren', $siren)->whereNull('company_id')->update(['company_id' => $entrepriseId]);
    }
}
