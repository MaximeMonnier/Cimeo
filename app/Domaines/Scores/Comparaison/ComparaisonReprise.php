<?php

namespace App\Domaines\Scores\Comparaison;

use App\Domaines\Commun\Comparaison\Comparable;
use App\Domaines\Scores\Ecriture\ScoresReprise;
use App\Domaines\Scores\Regles\JourDuCalcul;
use App\Domaines\Scores\Regles\Reprise\Difficultes;
use App\Domaines\Scores\Regles\Reprise\Fraicheur;
use App\Domaines\Scores\Regles\Reprise\Sante;
use App\Domaines\Scores\Regles\Reprise\Secteur;
use App\Domaines\Scores\Regles\Reprise\Taille;
use App\Models\OpportunityScore;

/**
 * Compare, entreprise par entreprise, la ligne de `opportunity_scores` que l'ancien calcul a écrite à celle que le
 * nouveau écrirait (ADR-011, ADR-016) : la note, le niveau, la confiance, les points de chaque critère et la
 * recommandation. Aucun appel extérieur : tout se lit en base, le nouveau calcul tourne dans la transaction que le banc
 * annule.
 *
 * Les écarts attendus sont ceux de la réécriture : une taille lue en tranche (tranche inconnue à 10 points, non plus « aucun
 * employé » à 5), une fraîcheur lue en mois entiers au jour de la comparaison (l'ancien score est figé à son calcul), des
 * difficultés sans raison à 5 points au lieu de 10, la confiance qui lit la tranche d'effectif au lieu de `effectifs > 0`,
 * la présence de comptes cherchée par SIREN (elle ne change que la recommandation), et le score d'une entreprise qui n'est plus cible, retiré.
 */
final class ComparaisonReprise implements Comparable
{
    /** `1` : une ligne existe dans `opportunity_scores`. */
    public const DANS_LES_SCORES = 'dans_les_scores';

    private const CRITERES = [
        'points_secteur' => Secteur::NOM,
        'points_taille' => Taille::NOM,
        'points_sante' => Sante::NOM,
        'points_fraicheur' => Fraicheur::NOM,
        'points_difficultes' => Difficultes::NOM,
    ];

    private const COLONNES = ['score', 'level', 'confidence', 'recommendation'];

    /**
     * Les `company_id` des scores que l'ancien calcul a écrits, tirés au hasard : les cibles sans score de l'ancien
     * calcul ne sont pas comparées ; elles se lisent dans la sortie de `scores:calculer-reprise`.
     *
     * @return list<int>
     */
    public function cles(int $echantillon): array
    {
        return OpportunityScore::query()
            ->select('company_id')
            ->inRandomOrder()
            ->limit($echantillon)
            ->pluck('company_id')
            ->all();
    }

    /**
     * @return array<string, scalar|null>
     */
    public function ancien(int|string $cle): array
    {
        return $this->valeurs(OpportunityScore::query()->where('company_id', $cle)->first());
    }

    public function preparer(int|string $cle): null
    {
        return null;
    }

    /**
     * @return array<string, scalar|null>
     */
    public function nouveau(int|string $cle, mixed $prepare): array
    {
        ScoresReprise::calculer([(int) $cle], JourDuCalcul::aujourdhui());
        ScoresReprise::retirerLesSorties(OpportunityScore::query()->where('company_id', $cle)->get(['id', 'company_id']));

        return $this->valeurs(OpportunityScore::query()->where('company_id', $cle)->first());
    }

    /**
     * @return array<string, scalar|null>
     */
    private function valeurs(?OpportunityScore $ligne): array
    {
        $valeurs = [self::DANS_LES_SCORES => $ligne === null ? '0' : '1'];

        foreach (self::COLONNES as $colonne) {
            $valeurs[$colonne] = $ligne?->getAttribute($colonne);
        }

        foreach (self::CRITERES as $colonne => $critere) {
            $valeurs[$colonne] = $ligne?->criteria_details[$critere]['score'] ?? null;
        }

        return $valeurs;
    }
}
