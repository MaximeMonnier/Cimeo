<?php

namespace App\Services\Scoring\Criteria\Vendeur;

use App\Services\NafService;

/**
 * Cessibilité d'un secteur — taux de cession du parc, pas volume brut.
 *
 * Barème dérivé de 175 854 cessions 2022-2025 rapportées au parc `sirene_entreprises` :
 * 10 pts = taux ≥ 2× la moyenne du marché (40,7 cessions / 1 000 entreprises), 6 pts = ≥ 1×,
 * 3 pts en dessous. Dérivation, mesures et limites du dénominateur : `app/Services/CLAUDE.md` §10.
 *
 * ⚠️ La carte est EXHAUSTIVE (les 25 familles) et `CriteresVocabulaireTest` le vérifie dans les
 *    deux sens. Une liste en opt-in laissait toute famille non citée tomber à 3 pts en silence —
 *    c'est arrivé cinq fois ici.
 */
class SecteurCessionCriterion implements VendeurCriterionInterface
{
    use IsBaseCriterion;

    private const PLANCHER = 3;

    /** Famille → points. Doit couvrir `config('naf.familles')` exactement. */
    private const CESSIBILITE = [
        // ≥ 2× la moyenne du marché
        'debits_boissons'             => 10,
        'restauration_traditionnelle' => 10,
        'commerce_alimentaire'        => 10,
        'restauration_rapide'         => 10,

        // ≥ 1× la moyenne
        'sante_pharmacie'             => 6,
        'artisanat_services'          => 6,
        'restauration'                => 6,
        'industrie_fabrication'       => 6,
        'commerce_non_alimentaire'    => 6,
        'hotellerie'                  => 6,

        // en dessous de la moyenne
        'automobile'                  => 3,
        'commerce_distribution'       => 3,
        'enseignement_formation'      => 3,
        // ⚠️ Taux surestimé : `sirene_entreprises` est importée en périmètre `commerciales` et ne
        //    contient aucune société civile, donc le dénominateur est tronqué (CLAUDE.md §8.5).
        //    Le classement tient a fortiori.
        'immobilier'                  => 3,
        'finance_assurance'           => 3,
        'arts_sport_loisirs'          => 3,
        'agriculture_sylviculture'    => 3,
        'logiciel_it'                 => 3,
        'energie_environnement'       => 3,
        'services_entreprises'        => 3,
        'conseil_services_b2b'        => 3,
        'btp_construction'            => 3,
        'medias_communication'        => 3,
        'transport_logistique'        => 3,
        'autres_non_classe'           => 3,
    ];

    public function __construct(
        protected NafService $nafService,
    ) {}

    public function getName(): string
    {
        return 'secteur_cession';
    }

    public function evaluate(array $data): array
    {
        $codeNaf = $data['code_naf'] ?? null;

        if (! $codeNaf) {
            return ['score' => self::PLANCHER, 'max' => 10, 'details' => 'Secteur NAF inconnu — score neutre'];
        }

        $slug  = $this->nafService->familleSlug($codeNaf);
        $score = self::CESSIBILITE[$slug] ?? self::PLANCHER;
        $nom   = $this->nafService->familleLabel($slug);

        if ($score >= 10) {
            return ['score' => $score, 'max' => 10, 'details' => "Secteur {$nom} — forte activité de cession historique"];
        }

        if ($score > self::PLANCHER) {
            return ['score' => $score, 'max' => 10, 'details' => "Secteur {$nom} — activité de cession modérée"];
        }

        // Le plancher affiche la division NAF, plus précise qu'une famille dont on ne retient rien.
        $label = $this->nafService->shortLabel($codeNaf);

        return ['score' => $score, 'max' => 10, 'details' => "Secteur {$label} — faible activité de cession historique"];
    }

    /** Exposée pour le garde-fou d'exhaustivité (`CriteresVocabulaireTest`). */
    public static function famillesClassees(): array
    {
        return array_keys(self::CESSIBILITE);
    }
}
