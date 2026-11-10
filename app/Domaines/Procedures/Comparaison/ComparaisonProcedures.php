<?php

namespace App\Domaines\Procedures\Comparaison;

use App\Domaines\Commun\AppelsExternes\Bodacc\BodaccConnecteur;
use App\Domaines\Commun\AppelsExternes\Bodacc\LireAnnoncesDuSiren;
use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Domaines\Commun\Comparaison\Comparable;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Procedures\Ecriture\AnnoncesProcedures;
use App\Domaines\Procedures\Regles\LectureAnnonce;
use App\Domaines\Procedures\Taches\LireAnnoncesBodacc;
use App\Domaines\Procedures\Taches\QualifierEntreprises;
use App\Models\BodaccAnnouncement;
use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;

/**
 * Compare, entreprise par entreprise, ce que l'ancien code a écrit à ce que le nouveau écrirait
 * d'après les annonces de procédure publiées qu'il connaîtra après la bascule (ADR-011, ADR-012).
 * `procedure_type` n'est pas comparé : l'ancien code y met le libellé du type d'avis.
 */
final class ComparaisonProcedures implements Comparable
{
    private const FAMILLE_DANS_LE_CONTENU = '% | Procédures collectives | %';

    public function __construct(private readonly Porte $porte) {}

    /**
     * Le drapeau de l'ancien code vient de mots-clés : des annonces de la famille l'ont à 0, et le
     * nouveau code les traite. Le texte de la famille les fait entrer dans l'échantillon.
     *
     * @return list<int>
     */
    public function cles(int $echantillon): array
    {
        return Company::query()
            ->where('siren', '<>', '')
            ->whereHas('bodaccAnnouncements', fn (Builder $annonces): Builder => $annonces->where(
                fn (Builder $procedures): Builder => $procedures
                    ->where('is_collective_procedure', true)
                    ->orWhere('content', 'like', self::FAMILLE_DANS_LE_CONTENU),
            ))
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
        return $this->valeurs($cle, 'is_collective_procedure', true) + ['annonces_siren_invalide' => '0'];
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

        return $this->commeApresLaBascule(array_values($annonces));
    }

    /**
     * Ne garde que ce que le nouveau code connaîtra : les annonces parues depuis le premier jour de
     * la tâche de nuit, et celles déjà en base, chez toute entreprise, car la reprise les rend à la
     * leur. Elles s'écrivent dans l'ordre de cette tâche, jour par jour et, dans un jour, du plus
     * grand numéro au plus petit.
     *
     * @param  list<array<string, mixed>>  $annonces
     * @return list<array<string, mixed>>
     */
    private function commeApresLaBascule(array $annonces): array
    {
        $estLue = fn (array $champs): bool => ($champs['dateparution'] ?? '') >= LireAnnoncesBodacc::PREMIER_JOUR;
        $identifiant = fn (array $champs): string => LectureAnnonce::procedure($champs)['external_id'];

        $connues = BodaccAnnouncement::query()
            ->whereIn('external_id', array_values(array_map($identifiant, array_filter($annonces, fn (array $champs): bool => ! $estLue($champs)))))
            ->pluck('external_id')
            ->flip();

        $retenues = array_values(array_filter(
            $annonces,
            fn (array $champs): bool => $estLue($champs) || $connues->has($identifiant($champs)),
        ));

        usort(
            $retenues,
            fn (array $a, array $b): int => [$a['dateparution'] ?? '', $b['numeroannonce'] ?? 0]
                <=> [$b['dateparution'] ?? '', $a['numeroannonce'] ?? 0],
        );

        return $retenues;
    }

    /**
     * @return array<string, string|null>
     */
    public function nouveau(int|string $cle, mixed $prepare): array
    {
        $sirenInvalides = 0;

        foreach ($prepare as $champs) {
            try {
                AnnoncesProcedures::ecrire($champs);
            } catch (SirenInvalide) {
                // La tâche de nuit écarte l'annonce et compte son échec : le rapport le compte aussi.
                $sirenInvalides++;
            }
        }

        $entreprise = Company::query()->with('bodaccAnnouncements')->findOrFail($cle);

        foreach (QualifierEntreprises::CALCULS as $calcul) {
            $calcul::calculer($entreprise);
        }

        return $this->valeurs($cle, 'famille_avis', 'collective') + ['annonces_siren_invalide' => (string) $sirenInvalides];
    }

    /**
     * Le compte d'annonces se limite aux annonces de procédure, chacun selon sa définition : les
     * lignes qui resteraient en base hors de la famille masqueraient une annonce perdue.
     *
     * @return array<string, string|null>
     */
    private function valeurs(int|string $cle, string $colonneDeProcedure, bool|string $valeurDeProcedure): array
    {
        $entreprise = Company::query()
            ->withCount([
                'bodaccAnnouncements' => fn (Builder $annonces): Builder => $annonces->where($colonneDeProcedure, $valeurDeProcedure),
                'procedureTimeline',
                'difficultyReasons',
            ])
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
