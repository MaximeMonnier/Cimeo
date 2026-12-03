<?php

namespace App\Domaines\Scores\Regles;

use App\Support\TrancheEffectif;

/**
 * Le barème du score vendeur, tel que l'ADR-016 le fixe (section « Barème du score vendeur », validé le
 * 2026-12-03 d'après la mesure sur le passé) : des points par signal, additionnés, plus un bonus d'annonce
 * de mise en vente, le tout plafonné à 100. Règle pure : l'entreprise lui est donnée, déjà lue à la date.
 *
 * Un signal sans donnée (chiffre d'affaires, résultat, ancienneté) vaut « inconnu » : 0 point, sans être
 * compté comme l'absence du signal ; la confiance dit la part des 100 points dont le signal est connu (R55).
 * Les signaux sortis du barème (secteur, âge du dirigeant, retard de dépôt, dissolution amiable, effectif)
 * sont lus et montrés sans donner de point.
 */
final class ScoreVendeur
{
    /** Incrémentée à chaque changement de points, de borne ou de signal : la nuit suivante recalcule les lignes notées. */
    public const VERSION = 1;

    public const CAPITAL = 27;

    public const DIRECTION_REPETEE = 23;

    public const DIRECTION_UNIQUE = 9;

    public const CHIFFRE_D_AFFAIRES = 20;

    public const PERTE = 15;

    public const SIEGE = 8;

    public const ANCIENNETE = 7;

    /** Changements de dirigeant publiés (24 mois) qui valent le palier le plus fort. */
    public const CHANGEMENTS_DE_DIRECTION_REPETES = 2;

    /** Chiffre d'affaires du dernier exercice, en euros, à partir duquel il donne ses points. */
    public const SEUIL_CHIFFRE_D_AFFAIRES = 2_000_000;

    /** Ancienneté, en années, à partir de laquelle elle donne ses points. */
    public const SEUIL_ANCIENNETE = 20;

    public const ANNONCE_OFFICIELLE = 'officielle';

    public const ANNONCE_AUTRE = 'autre';

    public const BONUS_ANNONCE_OFFICIELLE = 45;

    public const BONUS_ANNONCE_AUTRE = 25;

    /** Sources d'annonce dont la mention est officielle (même règle que `has_official_listing`). */
    public const SOURCES_OFFICIELLES = ['jal', 'greffe'];

    public const NOTE_MAX = 100;

    public const TRES_PROBABLE = 'tres_probable';

    public const PROBABLE = 'probable';

    public const POSSIBLE = 'possible';

    public const FAIBLE = 'faible';

    /** Note minimale de chaque niveau, du plus haut au plus bas ; sous la dernière : `faible`. */
    public const BORNES = [self::TRES_PROBABLE => 45, self::PROBABLE => 25, self::POSSIBLE => 10];

    public const CONFIANCE_HAUTE = 'high';

    public const CONFIANCE_MOYENNE = 'medium';

    public const CONFIANCE_BASSE = 'low';

    /** Part des 100 points dont le signal est connu, à partir de laquelle la confiance est moyenne. */
    public const SEUIL_CONFIANCE_MOYENNE = 60;

    /**
     * Le bonus d'une annonce active : l'annonce officielle si l'une des sources l'est, sinon une autre.
     *
     * @param  iterable<string>  $sourcesActives  la source de chaque annonce active de l'entreprise
     * @return string|null `ANNONCE_OFFICIELLE`, `ANNONCE_AUTRE`, ou null sans annonce active
     */
    public static function annonce(iterable $sourcesActives): ?string
    {
        $annonce = null;

        foreach ($sourcesActives as $source) {
            if (in_array($source, self::SOURCES_OFFICIELLES, true)) {
                return self::ANNONCE_OFFICIELLE;
            }

            $annonce = self::ANNONCE_AUTRE;
        }

        return $annonce;
    }

    /**
     * @param  string|null  $annonce  `annonce()` ; null à une date passée, `listings` ne gardant que les annonces présentes
     */
    public static function noter(EntrepriseALaDate $entreprise, ?string $annonce = null): NoteVendeur
    {
        $capital = $entreprise->changementDeCapital;
        $direction = $entreprise->changementsDeDirection;
        $perte = $entreprise->resultat !== null && $entreprise->resultat < 0;

        $details = [
            'changement_de_capital' => self::critere('Changement de capital publié (24 mois)', self::CAPITAL, $capital ? self::CAPITAL : 0, self::ouiNon($capital)),
            'changements_de_direction' => self::critere('Changements de dirigeant publiés (24 mois)', self::DIRECTION_REPETEE, match (true) {
                $direction >= self::CHANGEMENTS_DE_DIRECTION_REPETES => self::DIRECTION_REPETEE,
                $direction === 1 => self::DIRECTION_UNIQUE,
                default => 0,
            }, (string) $direction),
            'chiffre_d_affaires' => self::critere('Chiffre d\'affaires du dernier exercice', self::CHIFFRE_D_AFFAIRES, ($entreprise->chiffreAffaires ?? 0) >= self::SEUIL_CHIFFRE_D_AFFAIRES ? self::CHIFFRE_D_AFFAIRES : 0, self::valeur($entreprise->chiffreAffaires, ' €')),
            'resultat' => self::critere('Résultat du dernier exercice', self::PERTE, $perte ? self::PERTE : 0, match (true) {
                $entreprise->resultat === null => 'inconnu',
                $perte => 'perte',
                default => 'bénéfice',
            }),
            'changement_de_siege' => self::critere('Changement de siège publié (24 mois)', self::SIEGE, $entreprise->changementDeSiege ? self::SIEGE : 0, self::ouiNon($entreprise->changementDeSiege)),
            'anciennete' => self::critere('Ancienneté', self::ANCIENNETE, ($entreprise->anciennete ?? 0) >= self::SEUIL_ANCIENNETE ? self::ANCIENNETE : 0, self::valeur($entreprise->anciennete, ' ans')),
            'age_dirigeant' => self::critere('Âge du dirigeant principal', 0, 0, self::valeur($entreprise->age, ' ans')),
            'secteur' => self::critere('Secteur', 0, 0, $entreprise->famille ?? 'inconnu'),
            'retard_de_depot' => self::critere('Retard de dépôt des comptes', 0, 0, self::valeur($entreprise->retardDeDepotEnMois, ' mois')),
            'dissolution_amiable' => self::critere('Dissolution amiable déclarée (24 mois)', 0, 0, self::ouiNon($entreprise->dissolutionAmiable)),
            'effectif' => self::critere('Effectif', 0, 0, TrancheEffectif::label($entreprise->tranche) ?? 'inconnu'),
            'annonce' => self::critere('Annonce de mise en vente', self::BONUS_ANNONCE_OFFICIELLE, match ($annonce) {
                self::ANNONCE_OFFICIELLE => self::BONUS_ANNONCE_OFFICIELLE,
                self::ANNONCE_AUTRE => self::BONUS_ANNONCE_AUTRE,
                default => 0,
            }, match ($annonce) {
                self::ANNONCE_OFFICIELLE => 'officielle',
                self::ANNONCE_AUTRE => 'autre',
                default => 'aucune',
            }),
        ];

        $score = min(self::NOTE_MAX, array_sum(array_column($details, 'score')));
        $niveau = self::niveau($score);

        return new NoteVendeur(
            score: $score,
            niveau: $niveau,
            confiance: self::confiance($entreprise),
            details: $details,
            recommandation: self::recommandation($niveau),
        );
    }

    public static function niveau(int $score): string
    {
        foreach (self::BORNES as $niveau => $borne) {
            if ($score >= $borne) {
                return $niveau;
            }
        }

        return self::FAIBLE;
    }

    /**
     * La part des 100 points dont le signal est connu : 100 haute, `SEUIL_CONFIANCE_MOYENNE` ou plus
     * moyenne, en dessous basse. Chiffre d'affaires et résultat viennent du même exercice ; les changements
     * publiés au BODACC ne sont jamais inconnus.
     */
    private static function confiance(EntrepriseALaDate $entreprise): string
    {
        $inconnus = ($entreprise->chiffreAffaires === null ? self::CHIFFRE_D_AFFAIRES : 0)
            + ($entreprise->resultat === null ? self::PERTE : 0)
            + ($entreprise->anciennete === null ? self::ANCIENNETE : 0);
        $connus = self::NOTE_MAX - $inconnus;

        return match (true) {
            $connus === self::NOTE_MAX => self::CONFIANCE_HAUTE,
            $connus >= self::SEUIL_CONFIANCE_MOYENNE => self::CONFIANCE_MOYENNE,
            default => self::CONFIANCE_BASSE,
        };
    }

    private static function recommandation(string $niveau): string
    {
        return match ($niveau) {
            self::TRES_PROBABLE => 'Plusieurs signaux forts de cession convergent. Un contact rapide est recommandé.',
            self::PROBABLE => 'Des signaux significatifs de préparation à la cession. Un contact proactif est recommandé.',
            self::POSSIBLE => 'Quelques signaux de cession. La cession est possible à moyen terme : surveiller l\'évolution.',
            default => 'Aucun signal fort de cession. À surveiller dans le temps.',
        };
    }

    /**
     * @return array{score: int, max: int, label: string, details: string}
     */
    private static function critere(string $label, int $max, int $score, string $details): array
    {
        return ['score' => $score, 'max' => $max, 'label' => $label, 'details' => $details];
    }

    private static function ouiNon(bool $valeur): string
    {
        return $valeur ? 'oui' : 'non';
    }

    private static function valeur(?int $valeur, string $unite): string
    {
        return $valeur === null ? 'inconnu' : $valeur.$unite;
    }
}
