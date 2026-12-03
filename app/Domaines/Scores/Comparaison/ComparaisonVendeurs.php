<?php

namespace App\Domaines\Scores\Comparaison;

use App\Domaines\Commun\Comparaison\Comparable;
use App\Domaines\Scores\Ecriture\Vendeurs;
use App\Domaines\Scores\Regles\JourDuCalcul;
use App\Models\VendeurPotentiel;

/**
 * Compare, vendeur par vendeur, la ligne de `vendeur_potentiels` que l'ancien calcul a écrite à celle que le
 * nouveau écrirait (ADR-011, ADR-016) : la note du barème, la population, les signaux, le dirigeant principal, les
 * marques. Aucun appel extérieur : tout se lit en base, le nouveau calcul tourne dans la transaction que le banc annule.
 *
 * Les écarts attendus sont ceux de la réécriture : une population qui suit la définition de `METIER.md` (détention,
 * ventes de moins de deux ans, entreprises sans salarié ni chiffre d'affaires), un barème tiré de la mesure, un
 * dirigeant lu sur un seul mandat, des signaux lus par la règle commune des dirigeants et des modifications.
 */
final class ComparaisonVendeurs implements Comparable
{
    /** `1` : une ligne existe dans `vendeur_potentiels`, société de détention marquée comprise. */
    public const DANS_LA_POPULATION = 'dans_la_population';

    private const COLONNES = [
        'vendeur_score', 'vendeur_level', 'vendeur_confidence',
        'nb_signaux', 'dernier_signal', 'types_signaux', 'signal_direction', 'signal_capital', 'signal_siege', 'en_dissolution',
        'age_dirigeant', 'date_naissance_dirigeant', 'nom_dirigeant', 'fonction_dirigeant',
        'famille', 'code_postal', 'departement_carte', 'effectifs',
        'is_patrimonial', 'fragile', 'a_vendu_le', 'has_active_listing', 'has_official_listing', 'valuation_median',
    ];

    /**
     * Les SIREN des vendeurs que l'ancien calcul a écrits, tirés au hasard : les entrants du nouveau calcul, absents de
     * l'ancien, ne sont pas comparés ; ils se lisent dans la sortie de `scores:calculer-vendeurs`.
     *
     * @return list<string>
     */
    public function cles(int $echantillon): array
    {
        return VendeurPotentiel::query()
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
        return $this->valeurs(VendeurPotentiel::query()->where('siren', $cle)->first());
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
        Vendeurs::calculer([(string) $cle], JourDuCalcul::aujourdhui());

        return $this->valeurs(VendeurPotentiel::query()->where('siren', $cle)->first());
    }

    /**
     * @return array<string, scalar|null>
     */
    private function valeurs(?VendeurPotentiel $ligne): array
    {
        return [self::DANS_LA_POPULATION => $ligne === null ? '0' : '1']
            + array_combine(self::COLONNES, array_map(fn (string $colonne): mixed => $ligne?->getAttribute($colonne), self::COLONNES));
    }
}
