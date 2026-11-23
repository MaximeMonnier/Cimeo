<?php

namespace App\Domaines\Procedures\Ecriture;

use App\Domaines\Procedures\Regles\RaisonsDifficulte;
use App\Models\Company;
use Illuminate\Support\Facades\DB;

/**
 * Seul code du domaine qui écrit `difficulty_reasons` (règle 1 de l'ADR-010). Les annonces de
 * l'entreprise sont chargées par l'appelant.
 */
final class RaisonsEntreprise
{
    public static function calculer(Company $entreprise): void
    {
        $raisons = RaisonsDifficulte::detecter($entreprise->bodaccAnnouncements);

        DB::transaction(function () use ($entreprise, $raisons): void {
            $entreprise->difficultyReasons()->withTrashed()->forceDelete();
            $entreprise->difficultyReasons()->createMany($raisons);

            // Entreprise retirée : mêmes lignes à la corbeille que par `Company::booted()` au retrait.
            if ($entreprise->trashed()) {
                $entreprise->difficultyReasons()->delete();
            }
        });
    }
}
