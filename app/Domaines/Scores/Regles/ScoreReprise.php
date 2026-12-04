<?php

namespace App\Domaines\Scores\Regles;

use App\Domaines\Scores\Regles\Reprise\Difficultes;
use App\Domaines\Scores\Regles\Reprise\EntrepriseReprise;
use App\Domaines\Scores\Regles\Reprise\Fraicheur;
use App\Domaines\Scores\Regles\Reprise\Sante;
use App\Domaines\Scores\Regles\Reprise\Secteur;
use App\Domaines\Scores\Regles\Reprise\Taille;
use App\Services\NafService;
use App\Support\NiveauOpportunite;
use App\Support\TrancheEffectif;
use Carbon\CarbonImmutable;

/**
 * Le score reprise d'une cible, entreprise en difficulté à reprendre (ADR-016) : cinq critères, secteur 30, santé 25,
 * taille 20, fraîcheur 15, difficultés 10, additionnés sur 100. Les niveaux sont ceux de `NiveauOpportunite`. Règle
 * pure : l'entreprise lui est donnée, déjà lue, avec le jour du calcul.
 *
 * Points et paliers sont ceux de l'ancien barème (`App\Services\Scoring`, retiré en #577) ; quatre lectures changent : la taille se lit
 * en tranche d'effectif (la confiance aussi, qui ne lit plus `effectifs > 0`), la fraîcheur en mois entiers, « aucune
 * raison identifiée » vaut « inconnu », et la présence de comptes se cherche par SIREN.
 */
final class ScoreReprise
{
    /** Incrémentée à chaque changement de points, de borne ou de critère : la nuit suivante recalcule toutes les lignes. */
    public const VERSION = 2;

    public const NOTE_MAX = 100;

    public const CONFIANCE_HAUTE = 'high';

    public const CONFIANCE_MOYENNE = 'medium';

    public const CONFIANCE_BASSE = 'low';

    /** Données connues (tranche, secteur, timeline, raisons, santé) à partir desquelles la confiance est haute, puis moyenne. */
    private const DONNEES_CONFIANCE_HAUTE = 4;

    private const DONNEES_CONFIANCE_MOYENNE = 3;

    /** Part des points d'un critère, en pourcent, à partir de laquelle il est un point fort, puis sous laquelle il est un point d'attention. */
    private const POINT_FORT = 80;

    private const POINT_D_ATTENTION = 40;

    public static function noter(EntrepriseReprise $entreprise, CarbonImmutable $au, NafService $naf): NoteReprise
    {
        $criteres = [
            Secteur::NOM => Secteur::evaluer($entreprise->codeNaf, $naf),
            Taille::NOM => Taille::evaluer($entreprise->tranche),
            Sante::NOM => Sante::evaluer($entreprise->sante),
            Fraicheur::NOM => Fraicheur::evaluer($entreprise->dernierEvenement, $au),
            Difficultes::NOM => Difficultes::evaluer($entreprise->raisons, $entreprise->raisonsGraves),
        ];

        $score = (int) round(array_sum(array_column($criteres, 'score')) / array_sum(array_column($criteres, 'max')) * self::NOTE_MAX);
        $niveau = NiveauOpportunite::fromScore($score);

        return new NoteReprise(
            score: $score,
            niveau: $niveau,
            confiance: self::confiance($entreprise),
            criteres: $criteres,
            recommandation: self::recommandation($score, $niveau, $entreprise, $criteres),
        );
    }

    /**
     * Les mois entiers écoulés depuis le dernier événement, que la fraîcheur lit : l'empreinte de la ligne les contient.
     */
    public static function moisDepuisLEvenement(EntrepriseReprise $entreprise, CarbonImmutable $au): ?int
    {
        return $entreprise->dernierEvenement === null ? null : Fraicheur::mois($entreprise->dernierEvenement, $au);
    }

    private static function confiance(EntrepriseReprise $entreprise): string
    {
        $donnees = (int) TrancheEffectif::hasDeclaredStaff($entreprise->tranche)
            + (int) ($entreprise->codeNaf !== null && trim($entreprise->codeNaf) !== '')
            + (int) $entreprise->timeline
            + (int) ($entreprise->raisons > 0)
            + (int) ($entreprise->sante !== null && $entreprise->sante !== MarqueFragile::INCONNUE);

        return match (true) {
            $donnees >= self::DONNEES_CONFIANCE_HAUTE => self::CONFIANCE_HAUTE,
            $donnees >= self::DONNEES_CONFIANCE_MOYENNE => self::CONFIANCE_MOYENNE,
            default => self::CONFIANCE_BASSE,
        };
    }

    /**
     * @param  array<string, array{score: int, max: int, details: string}>  $criteres
     */
    private static function recommandation(int $score, string $niveau, EntrepriseReprise $entreprise, array $criteres): string
    {
        $phrases = [match ($niveau) {
            'excellent' => '🌟 Reprise M&A excellente.',
            'good' => '✅ Reprise intéressante qui mérite approfondissement.',
            'medium' => '⚠️ Reprise moyenne avec risques identifiés.',
            default => '❌ Reprise faible. Risques importants.',
        }];

        $forts = [];
        $faibles = [];

        foreach ($criteres as $nom => $critere) {
            $part = $critere['score'] / $critere['max'] * 100;

            if ($part >= self::POINT_FORT) {
                $forts[] = mb_strtolower($nom);
            } elseif ($part < self::POINT_D_ATTENTION) {
                $faibles[] = mb_strtolower($nom);
            }
        }

        if ($forts !== []) {
            $phrases[] = 'Points forts : '.implode(', ', $forts).'.';
        }

        if ($faibles !== []) {
            $phrases[] = 'Points d\'attention : '.implode(', ', $faibles).'.';
        }

        if ($entreprise->sante === MarqueFragile::REDRESSEMENT) {
            $phrases[] = 'Entreprise en redressement : potentiel de retournement si restructuration réussie.';
        } elseif ($entreprise->sante === MarqueFragile::LIQUIDATION) {
            $phrases[] = 'Liquidation : reprise d\'actifs uniquement. Valoriser le fonds de commerce et les immobilisations.';
        }

        // Suit le palier `good` : le conseil s'accorde au badge affiché, pas à un nombre figé.
        if (! $entreprise->aDesComptes && $score >= NiveauOpportunite::SEUIL_GOOD) {
            $phrases[] = '💡 Analyse financière recommandée pour confirmer viabilité.';
        }

        return implode(' ', $phrases);
    }
}
