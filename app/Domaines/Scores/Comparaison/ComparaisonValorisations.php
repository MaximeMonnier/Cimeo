<?php

namespace App\Domaines\Scores\Comparaison;

use App\Domaines\Commun\Comparaison\Comparable;
use App\Domaines\Scores\Ecriture\Valorisations;
use App\Domaines\Scores\Regles\JourDuCalcul;
use App\Models\CompanyValuation;

/**
 * Compare, SIREN par SIREN, la ligne de `company_valuations` que l'ancien calcul a écrite à celle que le nouveau écrirait
 * (ADR-011, ADR-016) : les trois bornes de la fourchette et la confiance. Aucun appel extérieur : tout se lit en base, le
 * nouveau calcul tourne dans la transaction que le banc annule.
 *
 * Les écarts attendus sont ceux de la réécriture : une seule base au lieu de la moyenne des méthodes applicables, un
 * effectif lu en tranche (bornes de la tranche pour la fourchette), aucun malus de liquidité (R39), aucun bonus des marchés
 * publics (R67), une cible sans base devenue non estimable au lieu de garder son ancienne valorisation (R49), et la
 * valorisation d'une entreprise qui n'est plus ni cible ni vendeur retirée (R48).
 */
final class ComparaisonValorisations implements Comparable
{
    /** `1` : une ligne existe dans `company_valuations`. */
    public const DANS_LES_VALORISATIONS = 'dans_les_valorisations';

    private const COLONNES = ['valuation_min', 'valuation_median', 'valuation_max', 'confidence'];

    /**
     * Les SIREN des valorisations que l'ancien calcul a écrites, tirés au hasard : les cibles sans valorisation de l'ancien
     * calcul ne sont pas comparées ; elles se lisent dans la sortie de `scores:valoriser`.
     *
     * @return list<string>
     */
    public function cles(int $echantillon): array
    {
        return CompanyValuation::query()
            ->whereNotNull('siren')
            ->select('siren')
            ->inRandomOrder()
            ->limit($echantillon)
            ->pluck('siren')
            ->all();
    }

    /**
     * @return array<string, scalar|null>
     */
    public function ancien(int|string $cle): array
    {
        return $this->valeurs(CompanyValuation::query()->where('siren', (string) $cle)->first());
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
        $au = JourDuCalcul::aujourdhui();

        Valorisations::calculer([(string) $cle], $au);
        Valorisations::retirerLesSorties(CompanyValuation::query()->where('siren', (string) $cle)->get(['id', 'siren']), $au);

        return $this->valeurs(CompanyValuation::query()->where('siren', (string) $cle)->first());
    }

    /**
     * @return array<string, scalar|null>
     */
    private function valeurs(?CompanyValuation $ligne): array
    {
        $valeurs = [self::DANS_LES_VALORISATIONS => $ligne === null ? '0' : '1'];

        foreach (self::COLONNES as $colonne) {
            $valeurs[$colonne] = $ligne?->getAttribute($colonne);
        }

        return $valeurs;
    }
}
