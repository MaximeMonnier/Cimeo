<?php

namespace App\Services\Scoring;

use App\Services\Scoring\Criteria\Vendeur\AgeDirigeantCriterion;
use App\Services\Scoring\Criteria\Vendeur\AncienneteCriterion;
use App\Services\Scoring\Criteria\Vendeur\DissolutionAmiableCriterion;
use App\Services\Scoring\Criteria\Vendeur\IntensiteSignauxCriterion;
use App\Services\Scoring\Criteria\Vendeur\ListingDetectedCriterion;
use App\Services\Scoring\Criteria\Vendeur\RetardDepotCriterion;
use App\Services\Scoring\Criteria\Vendeur\SecteurCessionCriterion;
use App\Services\Scoring\Criteria\Vendeur\TypeSignauxCriterion;
use App\Services\Scoring\Criteria\Vendeur\VendeurCriterionInterface;
use App\Services\Scoring\DTOs\VendeurScore;

class VendeurScorer
{
    /** @var VendeurCriterionInterface[] */
    private array $criteria;

    public function __construct(
        AgeDirigeantCriterion $ageDirigeant,
        IntensiteSignauxCriterion $intensite,
        TypeSignauxCriterion $typeSignaux,
        AncienneteCriterion $anciennete,
        SecteurCessionCriterion $secteur,
        RetardDepotCriterion $retardDepot,
        ListingDetectedCriterion $listingDetected,
        DissolutionAmiableCriterion $dissolutionAmiable,
    ) {
        $this->criteria = [
            $ageDirigeant,
            $intensite,
            $typeSignaux,
            $anciennete,
            $secteur,
            $retardDepot,
            $listingDetected,
            $dissolutionAmiable,
        ];
    }

    /**
     * @param  array<string, mixed>  $data  Row depuis bodacc_scan (+ LEFT JOIN companies)
     */
    public function score(array $data): VendeurScore
    {
        $baseScore = 0;   // Points des critères de base (normalisés)
        $baseMax   = 0;   // Dénominateur de normalisation (critères de base uniquement)
        $bonusRaw  = 0;   // Points bonus ajoutés directement (hors normalisation)
        $criteria  = [];

        foreach ($this->criteria as $criterion) {
            $result = $criterion->evaluate($data);

            $criteria[$criterion->getName()] = [
                'score'   => $result['score'],
                'max'     => $result['max'],
                'label'   => $this->getCriterionLabel($criterion->getName()),
                'details' => $result['details'],
            ];

            if ($criterion->isBonus()) {
                // Bonus : s'ajoute directement au score final sans gonfler le dénominateur.
                // Cela évite de pénaliser les entreprises sans annonce/dissolution.
                $bonusRaw += $result['score'];
            } else {
                $baseScore += $result['score'];
                $baseMax   += $result['max'];
            }
        }

        // Score de base normalisé sur 100, puis bonus ajouté (plafonné à 100)
        $baseNormalized = $baseMax > 0 ? (int) round(($baseScore / $baseMax) * 100) : 0;
        $score          = min(100, $baseNormalized + $bonusRaw);
        $level          = $this->resolveLevel($score);
        $confidence     = $this->resolveConfidence($data);

        return new VendeurScore(
            score: $score,
            level: $level,
            confidence: $confidence,
            criteria: $criteria,
            recommendation: $this->buildRecommendation($score, $level, $data),
        );
    }

    private function resolveLevel(int $score): string
    {
        return match (true) {
            $score >= 70 => 'tres_probable',
            $score >= 50 => 'probable',
            $score >= 30 => 'possible',
            default      => 'faible',
        };
    }

    private function resolveConfidence(array $data): string
    {
        $knownFields = 0;

        if (! empty($data['date_naissance_dirigeant'])) {
            $knownFields++;
        }
        if (! empty($data['date_creation_entreprise'])) {
            $knownFields++;
        }
        if (! empty($data['code_naf'])) {
            $knownFields++;
        }
        if ((int) ($data['nb_signaux'] ?? 0) > 0) {
            $knownFields++;
        }

        return match (true) {
            $knownFields >= 4 => 'high',
            $knownFields >= 2 => 'medium',
            default           => 'low',
        };
    }

    private function buildRecommendation(int $score, string $level, array $data): string
    {
        $nom    = $data['raison_sociale'] ?? $data['siren'] ?? 'Cette entreprise';
        $siren  = $data['siren'] ?? '';
        $nbSig  = (int) ($data['nb_signaux'] ?? 0);

        return match ($level) {
            'tres_probable' => "{$nom} présente de forts signaux de cession imminente. Plusieurs indicateurs convergent (âge dirigeant, signaux BODACC). Contacter rapidement.",
            'probable'      => "{$nom} montre des signaux significatifs de préparation à la cession. Un contact proactif est recommandé.",
            'possible'      => "{$nom} affiche {$nbSig} signal(s) de modification. La cession est possible à moyen terme — surveiller l'évolution.",
            default         => "{$nom} ne présente pas de signaux forts de cession imminente. À surveiller dans le temps.",
        };
    }

    private function getCriterionLabel(string $name): string
    {
        return match ($name) {
            'age_dirigeant'    => 'Âge du dirigeant',
            'intensite_signaux' => 'Intensité des signaux',
            'type_signaux'     => 'Types de signaux',
            'anciennete'       => 'Ancienneté entreprise',
            'secteur_cession'  => 'Secteur & activité de cession',
            'retard_depot'      => 'Retard de dépôt comptable',
            'listing_detected'  => 'Annonce de cession officielle',
            'dissolution_amiable' => 'Dissolution amiable déclarée',
            default             => $name,
        };
    }
}
