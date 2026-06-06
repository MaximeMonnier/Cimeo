<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * Tranches de fraîcheur de la carte d'accueil (`/`) — source unique des périodes 7/30/90/365 jours.
 *
 * Utilisé des deux côtés pour garantir la cohérence cercles ↔ tableau :
 *  - CARTE (compteurs par tranche pré-calculés) : `cutoffs()` alimente les `SUM(date >= cutoff)`
 *    dans AnalyticsRepository::getCarteOpportunites() + VendeurRepository::getVendeursByDeptFamille()
 *    / getListingsMapData() ;
 *  - TABLEAU (filtre serveur `since_days`) : `daysFor()` valide la période reçue, `cutoffFor()`
 *    fournit la date de coupure appliquée dans les méthodes paginées.
 *
 * Champs de fraîcheur par couche : reprises → `procedure_date`, vendeurs → `dernier_signal`,
 * annonces → `date_publication`.
 */
class Freshness
{
    /** Tranches exposées (jours). Doivent rester alignées avec le segmented control de Carte.tsx. */
    public const PERIODS = [7, 30, 90, 365];

    /**
     * Dates de coupure ordonnées [d7, d30, d90, d365] au format YYYY-MM-DD, relatives à maintenant.
     * Pour les SUM conditionnels des agrégations carte.
     *
     * @return array{0:string,1:string,2:string,3:string}
     */
    public static function cutoffs(): array
    {
        $now = Carbon::now();

        return array_map(
            fn (int $days) => $now->copy()->subDays($days)->toDateString(),
            self::PERIODS,
        );
    }

    /** Nombre de jours valide pour une période front ('7'|'30'|'90'|'365'), sinon null ('all'/invalide). */
    public static function daysFor(int|string|null $period): ?int
    {
        $days = (int) $period;

        return in_array($days, self::PERIODS, true) ? $days : null;
    }

    /** Date de coupure (YYYY-MM-DD) pour une période front, ou null si 'all'/invalide. */
    public static function cutoffFor(int|string|null $period): ?string
    {
        $days = self::daysFor($period);

        return $days === null ? null : Carbon::now()->subDays($days)->toDateString();
    }
}
