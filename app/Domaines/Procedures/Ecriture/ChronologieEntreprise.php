<?php

namespace App\Domaines\Procedures\Ecriture;

use App\Domaines\Procedures\Regles\Chronologie;
use App\Models\Company;
use Illuminate\Support\Facades\DB;

/**
 * Seul code du domaine qui écrit `procedure_timeline` (règle 1 de l'ADR-010). Les annonces de
 * l'entreprise sont chargées par l'appelant.
 */
final class ChronologieEntreprise
{
    public static function calculer(Company $entreprise): void
    {
        $evenements = Chronologie::evenements($entreprise->bodaccAnnouncements);

        DB::transaction(function () use ($entreprise, $evenements): void {
            $entreprise->procedureTimeline()->withTrashed()->forceDelete();
            $entreprise->procedureTimeline()->createMany($evenements);

            // Entreprise retirée : mêmes lignes à la corbeille que par `Company::booted()` au retrait.
            if ($entreprise->trashed()) {
                $entreprise->procedureTimeline()->delete();
            }
        });
    }
}
