<?php

namespace App\Domaines\Scores\Regles;

use App\Models\Vente;

/**
 * Ce que comptent les mesures sur le passé (`MesureDesSignaux`, `VerificationDuScoreVendeur`, ADR-016) : la part des
 * vendues dans un groupe, son rapport à celle de la population, et les ventes d'entreprises entières. Règle pure.
 */
final class TauxDeVente
{
    /**
     * Part des vendues parmi les porteurs ; null sans porteur.
     *
     * @param  array{porteurs: int, vendues: int}  $compte
     */
    public static function taux(array $compte): ?float
    {
        return $compte['porteurs'] === 0 ? null : $compte['vendues'] / $compte['porteurs'];
    }

    /** Taux d'un groupe divisé par celui de la population ; null si l'un manque ou si la population n'a vendu aucune. */
    public static function rapport(?float $taux, ?float $tauxDePopulation): ?float
    {
        return $taux === null || $tauxDePopulation === null || $tauxDePopulation === 0.0 ? null : $taux / $tauxDePopulation;
    }

    /**
     * Une vente d'entreprise entière est prouvée : presse ou tribunal, la référence du barème (ADR-016).
     *
     * @param  list<string>  $preuves
     */
    public static function presseOuTribunal(array $preuves): bool
    {
        return array_intersect($preuves, [Vente::PRESSE, Vente::TRIBUNAL]) !== [];
    }
}
