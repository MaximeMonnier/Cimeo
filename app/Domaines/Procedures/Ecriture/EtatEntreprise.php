<?php

namespace App\Domaines\Procedures\Ecriture;

use App\Domaines\Commun\Provenance\Provenance;
use App\Domaines\Procedures\Regles\Etat;
use App\Domaines\Procedures\Regles\EtatProcedure;
use App\Domaines\Procedures\Regles\MiseEnVenteJudiciaire;
use App\Models\Company;
use Illuminate\Support\Facades\Date;

/**
 * Seul code du domaine qui écrit l'état de procédure de `companies` (règle 1 de l'ADR-010).
 * Les annonces de l'entreprise sont chargées par l'appelant. La marque « fragile » (`health_status`),
 * qui lit cet état, est écrite par le domaine des scores (ADR-016).
 */
final class EtatEntreprise
{
    public const SOURCE = 'bodacc';

    public static function calculer(Company $entreprise): void
    {
        $etat = EtatProcedure::calculer($entreprise->bodaccAnnouncements);
        $enProcedureOuSousPlan = in_array($etat->valeur, [Etat::EN_COURS, Etat::SOUS_PLAN], true);
        $vente = MiseEnVenteJudiciaire::lire($entreprise->bodaccAnnouncements, $etat);

        Provenance::ecrire($entreprise, 'procedure', [
            'is_target' => $etat->valeur === Etat::EN_COURS,
            'procedure_etat' => $etat->valeur,
            'procedure_type' => $enProcedureOuSousPlan ? $etat->type : null,
            'procedure_date' => $enProcedureOuSousPlan ? $etat->date : null,
            'procedure_maintien_jusqu_au' => $vente['maintien_jusqu_au'],
            'procedure_offres_avant_le' => $vente['offres_avant_le'],
        ], self::SOURCE, Date::now());
    }
}
