<?php

namespace App\Domaines\Procedures\Regles;

use App\Models\BodaccAnnouncement;

/**
 * Déduit l'état de la procédure d'une entreprise de ses annonces (ADR-012). La même règle est
 * écrite en SQL dans `database/audit/mesures-metier.sql`, bloc « État de procédure ».
 */
final class EtatProcedure
{
    private const FAMILLE = 'collective';

    /**
     * @param  iterable<BodaccAnnouncement>  $annonces
     */
    public static function calculer(iterable $annonces): Etat
    {
        $annoncesDeLaFamille = collect($annonces)
            ->filter(fn (BodaccAnnouncement $annonce): bool => $annonce->famille_avis === self::FAMILLE)
            ->sortBy([['date', 'asc'], ['id', 'asc']])
            ->values();

        if ($annoncesDeLaFamille->isEmpty()) {
            return Etat::vide();
        }

        $valeur = Etat::EN_COURS;
        $type = null;
        $typeAvantConversion = null;
        $annonceQuiFixe = null;

        foreach ($annoncesDeLaFamille as $annonce) {
            $effet = NatureJugement::effet($annonce->nature_jugement, $annonce->complement_jugement);

            if ($effet->sorte === Effet::SANS_EFFET) {
                continue;
            }

            if ($effet->sorte === Effet::CONVERSION) {
                $typeAvantConversion = $type;
            }

            [$valeur, $type] = match ($effet->sorte) {
                Effet::PLAN => [Etat::SOUS_PLAN, $type ?? Etat::INCONNU],
                Effet::FIN => [Etat::CLOSE, null],
                Effet::RETRACTATION => [Etat::EN_COURS, $typeAvantConversion ?? Etat::INCONNU],
                default => [Etat::EN_COURS, $effet->type],
            };
            $annonceQuiFixe = $annonce;
        }

        $annonceDatee = $annonceQuiFixe ?? $annoncesDeLaFamille->last();

        return new Etat(
            $valeur,
            $annonceQuiFixe === null ? Etat::INCONNU : $type,
            $annonceDatee->date_jugement ?? $annonceDatee->date,
        );
    }
}
