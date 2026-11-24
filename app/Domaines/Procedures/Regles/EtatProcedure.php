<?php

namespace App\Domaines\Procedures\Regles;

use App\Models\BodaccAnnouncement;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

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
        $annoncesDeLaFamille = self::annoncesDeLaFamille($annonces);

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
            self::dateDuJugement($annonceDatee),
        );
    }

    /**
     * @param  iterable<BodaccAnnouncement>  $annonces
     * @return Collection<int, BodaccAnnouncement> de la plus ancienne à la plus récente
     */
    public static function annoncesDeLaFamille(iterable $annonces): Collection
    {
        return collect($annonces)
            ->filter(fn (BodaccAnnouncement $annonce): bool => $annonce->famille_avis === self::FAMILLE)
            ->sortBy([['date', 'asc'], ['date_jugement', 'asc'], ['id', 'asc']])
            ->values();
    }

    /**
     * Les annonces de la famille qui portent une date : une annonce sans date de jugement ni de
     * parution ne donne ni événement ni contact (ADR-012), leurs colonnes de date étant NOT NULL.
     *
     * @param  iterable<BodaccAnnouncement>  $annonces
     * @return Collection<int, BodaccAnnouncement> de la plus ancienne à la plus récente
     */
    public static function annoncesDatees(iterable $annonces): Collection
    {
        return self::annoncesDeLaFamille($annonces)
            ->filter(fn (BodaccAnnouncement $annonce): bool => self::dateDuJugement($annonce) !== null)
            ->values();
    }

    /**
     * @return CarbonInterface|null la date du jugement, sinon celle de la parution
     */
    public static function dateDuJugement(BodaccAnnouncement $annonce): ?CarbonInterface
    {
        return $annonce->date_jugement ?? $annonce->date;
    }
}
