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
        // `contacts_judiciaires.date` est NOT NULL : une annonce sans aucune date n'a pas de contact.
        $contacts = EtatProcedure::annoncesDeLaFamille($entreprise->bodaccAnnouncements)
            ->filter(fn (BodaccAnnouncement $annonce): bool => EtatProcedure::dateDuJugement($annonce) !== null)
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
