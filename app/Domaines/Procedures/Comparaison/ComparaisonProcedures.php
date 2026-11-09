<?php

namespace App\Domaines\Procedures\Comparaison;

use App\Domaines\Commun\AppelsExternes\Bodacc\BodaccConnecteur;
use App\Domaines\Commun\AppelsExternes\Bodacc\LireAnnoncesDuSiren;
use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Domaines\Commun\Comparaison\Comparable;
use App\Domaines\Procedures\Ecriture\AnnoncesProcedures;
use App\Domaines\Procedures\Taches\QualifierEntreprises;
use App\Models\Company;

/**
 * Compare, entreprise par entreprise, ce que l'ancien code a écrit à ce que le nouveau écrirait
 * d'après toutes les annonces de procédure publiées (ADR-011, ADR-012). `procedure_type` n'est
 * pas comparé : l'ancien code y met le libellé du type d'avis. La lecture n'a pas la borne du
 * 2022-01-01 de la tâche de nuit : un écart dû à une annonce plus ancienne n'existera pas après la bascule.
 */
final class ComparaisonProcedures implements Comparable
{
    public function __construct(private readonly Porte $porte) {}

    /**
     * @return list<int>
     */
    public function cles(int $echantillon): array
    {
        return Company::query()
            ->whereNotNull('siren')
            ->where('siren', '<>', '')
            ->has('bodaccAnnouncements')
            ->inRandomOrder()
            ->limit($echantillon)
            ->pluck('id')
            ->all();
    }

    /**
     * @return array<string, string|null>
     */
    public function ancien(int|string $cle): array
    {
        return $this->valeurs($cle);
    }

    /**
     * @return list<array<string, mixed>> les champs de chaque annonce
     *
     * @throws EchecAppelExterne
     */
    public function preparer(int|string $cle): array
    {
        $siren = Company::query()->whereKey($cle)->valueOrFail('siren');
        $connecteur = new BodaccConnecteur;
        $annonces = [];
        $debut = 0;

        do {
            // Sans statut introuvable : un 404 sur une recherche est un échec, pas une absence d'annonces.
            $page = $this->porte->envoyer('bodacc', $connecteur, new LireAnnoncesDuSiren($siren, $debut), ['nhits', 'records'], [])->corps;

            foreach ($page['records'] as $enregistrement) {
                $annonces[$enregistrement['recordid']] = $enregistrement['fields'];
            }

            $debut += LireAnnoncesDuSiren::LIGNES;
        } while ($debut < $page['nhits']);

        // Le tri par date a des ex æquo : une page décalée doit se voir, pas passer pour un écart.
        if (count($annonces) !== $page['nhits']) {
            throw new EchecAppelExterne('bodacc', null, 'SIREN '.$siren.' : '.count($annonces).' annonces distinctes lues pour '.$page['nhits']);
        }

        return array_values($annonces);
    }

    /**
     * @return array<string, string|null>
     */
    public function nouveau(int|string $cle, mixed $prepare): array
    {
        foreach ($prepare as $champs) {
            AnnoncesProcedures::ecrire($champs);
        }

        $entreprise = Company::query()->with('bodaccAnnouncements')->findOrFail($cle);

        foreach (QualifierEntreprises::CALCULS as $calcul) {
            $calcul::calculer($entreprise);
        }

        return $this->valeurs($cle);
    }

    /**
     * @return array<string, string|null>
     */
    private function valeurs(int|string $cle): array
    {
        $entreprise = Company::query()
            ->withCount(['bodaccAnnouncements', 'procedureTimeline', 'difficultyReasons'])
            ->findOrFail($cle);

        return [
            'is_target' => $entreprise->is_target ? '1' : '0',
            'health_status' => $entreprise->health_status,
            'procedure_date' => $entreprise->procedure_date?->format('Y-m-d'),
            'bodacc_announcements' => (string) $entreprise->bodacc_announcements_count,
            'procedure_timeline' => (string) $entreprise->procedure_timeline_count,
            'difficulty_reasons' => (string) $entreprise->difficulty_reasons_count,
        ];
    }
}
