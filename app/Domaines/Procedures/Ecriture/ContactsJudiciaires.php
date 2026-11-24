<?php

namespace App\Domaines\Procedures\Ecriture;

use App\Domaines\Procedures\Regles\ContactJudiciaire;
use App\Domaines\Procedures\Regles\EtatProcedure;
use App\Models\BodaccAnnouncement;
use App\Models\Company;
use Illuminate\Support\Facades\DB;

/**
 * Seul code du domaine qui écrit `contacts_judiciaires` (règle 1 de l'ADR-010). Les annonces de
 * l'entreprise sont chargées par l'appelant.
 */
final class ContactsJudiciaires
{
    public static function calculer(Company $entreprise): void
    {
        // Insérés dans l'ordre des annonces : `Company::contactsJudiciaires()` range par `id`.
        $contacts = EtatProcedure::annoncesDatees($entreprise->bodaccAnnouncements)
            ->flatMap(fn (BodaccAnnouncement $annonce): array => array_map(
                fn (array $contact): array => $contact + [
                    'bodacc_announcement_id' => $annonce->id,
                    'date' => EtatProcedure::dateDuJugement($annonce),
                ],
                ContactJudiciaire::contacts($annonce->complement_jugement),
            ))
            ->all();

        DB::transaction(function () use ($entreprise, $contacts): void {
            $entreprise->contactsJudiciaires()->reorder()->delete();
            $entreprise->contactsJudiciaires()->createMany($contacts);
        });
    }
}
