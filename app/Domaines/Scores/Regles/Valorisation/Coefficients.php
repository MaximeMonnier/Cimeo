<?php

namespace App\Domaines\Scores\Regles\Valorisation;

/**
 * Les coefficients de la valorisation (ADR-016). Les valeurs sont celles de l'ancien calcul
 * (`App\Services\Valuation`), recopiées ici pour que le domaine ne l'appelle pas (ADR-010) : l'ancien calcul, plus planifié
 * depuis la bascule du lot (#576), sort en #577. `debt_ratio` et `liquidity_ratio`, jamais écrits, ne sont plus lus (R39). Règles pures.
 */
final class Coefficients
{
    /** Plafond de chaque borne d'une valorisation, en euros : au-dessus, la donnée est tenue pour fausse. */
    public const PLAFOND = 500_000_000;

    /** Sans difficulté connue (`MarqueFragile::INCONNUE`, ou santé vide) : l'entreprise est tenue pour saine (#604). */
    private const SAINE = 1.0;

    /** Un chiffre d'affaires hors de ces bornes n'est pas une base (trop petit pour être un chiffre, ou aberrant). */
    public const CA_MIN = 10_000;

    public const CA_MAX = 1_000_000_000;

    /** Capitaux propres au-delà desquels la donnée est tenue pour aberrante. */
    public const CAPITAUX_MAX = 1_000_000_000;

    /** Part de la valeur théorique d'une entreprise qui garde son activité, selon sa santé (base chiffre d'affaires). */
    public static function santeChiffreAffaires(?string $sante): float
    {
        return match ($sante) {
            'liquidation' => 0.15,
            'judicial_recovery' => 0.40,
            'collective_procedure' => 0.60,
            'in_difficulty' => 0.75,
            default => self::SAINE,
        };
    }

    /** Idem pour la base effectif. */
    public static function santeEffectif(?string $sante): float
    {
        return match ($sante) {
            'liquidation' => 0.20,
            'judicial_recovery' => 0.50,
            'collective_procedure' => 0.65,
            'in_difficulty' => 0.75,
            default => self::SAINE,
        };
    }

    /** Part de l'actif net récupérable en cas de cession, selon la santé (base capitaux propres). */
    public static function santeCapitaux(?string $sante): float
    {
        return match ($sante) {
            'liquidation' => 0.30,
            'judicial_recovery' => 0.65,
            'collective_procedure' => 0.75,
            'in_difficulty' => 0.85,
            default => self::SAINE,
        };
    }

    /** Une valeur ramenée sous le plafond. */
    public static function plafonner(int $valeur): int
    {
        return min($valeur, self::PLAFOND);
    }

    /** 5 % de moins par raison de difficulté identifiée, 25 % au plus ; aucune raison identifiée ne décote pas (ADR-016). */
    public static function difficultes(int $raisons): float
    {
        return 1.0 - min($raisons * 0.05, 0.25);
    }

    /**
     * Selon la marge nette de l'exercice : résultat inconnu 0,90 ; déficit ou nul 0,85 ; puis de 1,0 à 1,20.
     */
    public static function rentabilite(?int $resultat, int $chiffreAffaires): float
    {
        if ($resultat === null) {
            return 0.90;
        }

        if ($resultat <= 0) {
            return 0.85;
        }

        $marge = $resultat / $chiffreAffaires * 100;

        return match (true) {
            $marge > 15 => 1.20,
            $marge > 10 => 1.15,
            $marge > 5 => 1.10,
            $marge > 2 => 1.05,
            default => 1.0,
        };
    }

    /**
     * Selon la croissance du chiffre d'affaires depuis l'exercice précédent ; sans exercice précédent exploitable, 1,0.
     */
    public static function croissance(int $chiffreAffaires, ?int $precedent): float
    {
        if ($precedent === null || $precedent <= 0) {
            return 1.0;
        }

        $taux = ($chiffreAffaires - $precedent) / $precedent * 100;

        return match (true) {
            $taux > 20 => 1.15,
            $taux > 10 => 1.10,
            $taux > 5 => 1.05,
            $taux < -10 => 0.90,
            $taux < -5 => 0.95,
            default => 1.0,
        };
    }

    /**
     * Coefficient d'âge d'un bilan ancien, selon le nombre d'années civiles entre la clôture et le jour du calcul.
     */
    public static function ageDuBilan(int $annees): float
    {
        return match (true) {
            $annees <= 1 => 1.0,
            $annees === 2 => 0.95,
            $annees === 3 => 0.90,
            default => 0.85,
        };
    }
}
