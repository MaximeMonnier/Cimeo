<?php

namespace App\Domaines\Identite\Taches;

use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Identite\Ecriture\IdentiteEntreprise;
use App\Models\Company;

/**
 * Supprime définitivement l'entreprise au SIREN vide, retirée ou non (ADR-013, reprise), créée
 * par l'ancienne synchronisation INSEE sur ses réponses d'erreur. Une entreprise au SIREN vide
 * qui porte encore une annonce est un échec, et rien n'est supprimé : ses annonces partiraient
 * avec elle. Hors chaîne : lancée une fois, à la main.
 */
final class SupprimerSirenVide extends Tache
{
    protected $signature = 'identite:supprimer-siren-vide';

    protected $description = 'Supprime définitivement l\'entreprise au SIREN vide qui ne porte aucune annonce';

    protected function executer(): void
    {
        $entreprises = Company::withTrashed()->where('siren', '')->withCount('bodaccAnnouncements')->get();

        foreach ($entreprises as $entreprise) {
            if ($entreprise->getAttribute('bodacc_announcements_count') > 0) {
                $this->echec('entreprise au SIREN vide qui porte encore des annonces', [
                    'id' => $entreprise->id,
                    'annonces' => $entreprise->getAttribute('bodacc_announcements_count'),
                ]);

                continue;
            }

            IdentiteEntreprise::supprimerDefinitivement($entreprise);
            $this->traite();
        }
    }
}
