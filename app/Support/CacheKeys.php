<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Registre unique des clés de cache applicatives.
 *
 * ⚠️ Une clé se déclare ICI et nulle part ailleurs — c'est ce qui rend un bump de version
 *    impossible à faire à moitié. Trois `Cache::forget` ont pointé des versions mortes
 *    (`vendeur.analyse.v1` quand le repository écrivait `v4`) : une purge désalignée ne lève
 *    rien, elle cesse simplement de purger. Garde-fou : `CacheKeysCentralisationTest`.
 */
final class CacheKeys
{
    // ── Appels externes — écrit et lu par `App\Domaines\Commun\AppelsExternes\LimiteDebit` ──

    /** Instant, en millisecondes, du dernier envoi compté dans une limite qui espace ses envois. */
    public static function dernierAppelExterne(string $limite): string
    {
        return 'appels-externes.dernier.'.$limite;
    }

    // ── Dashboard (/tableau-de-bord) — réchauffé par `dashboard:warm` ─────────────────────

    const DASHBOARD_STATS = 'dashboard.stats';

    const DASHBOARD_TOP_OPPORTUNITIES = 'dashboard.top_opportunities_v2';

    // ── Analytics (/analytics) — réchauffé par `analytics:warm` ──────────────────────────

    const ANALYTICS_INDEX = 'analytics.index';

    const ANALYTICS_TOP_OPPORTUNITIES = 'analytics.top_opportunities_v2';

    const ANALYTICS_TOP_NAF_CODES = 'analytics.top_naf_codes.v4';

    /** Timeline BODACC, cachée par valeur de `months` (6/12/24) — les 3 vues sont réchauffées. */
    public static function analyticsTimeline(int $months): string
    {
        return 'analytics.timeline.v1.'.$months;
    }

    /** Markers de la carte Analytics — payload dépendant du jeu de départements demandé. */
    public static function analyticsCompaniesMap(array $departments, bool $includeUnscored): string
    {
        return 'analytics.companies_map.v2.'
            .($includeUnscored ? 'all.' : '')
            .md5(implode(',', $departments));
    }

    const OPPORTUNITIES_STATS = 'opportunities.stats';

    /** TTL 600 s — miroir d'`AdminStatusService::AGGREGATES_TTL`, réchauffé par `admin:warm-status`. */
    const ADMIN_STATUS_AGGREGATES = 'admin.status.aggregates';

    // ── Carte d'accueil (/) — couches agrégées par (département × famille) ───────────────

    const CARTE_OPPORTUNITES = 'carte.opportunites_dept_famille.v4'; // v2: toutes les reprises (is_target) · v3: + compteurs par tranche de fraîcheur (7/30/90/365j)

    const CARTE_VENDEURS = 'carte.vendeurs_dept_famille.v4';     // v2: + compteurs par tranche de fraîcheur (7/30/90/365j)

    // Date de la donnée la plus récente de chaque couche — affichée sous le filtre « Fraîcheur »,
    // qui sinon ne dit pas sur quel stock il porte (les 3 couches n'avancent pas au même rythme).
    const CARTE_FRESHNESS_REPRISES = 'carte.freshness_reprises.v1'; // MAX(procedure_date) sur is_target — ~30 ms, seule des 3 à coûter

    const CARTE_FRESHNESS_VENDEUR = 'carte.freshness_vendeur.v2';  // MAX(dernier_signal) + MAX(date_publication) — <1 ms

    /**
     * Compteur de la source « Marché » du tableau de la carte d'accueil.
     * ⚠️ Ce cache n'est pas un confort : le tableau redemande ses compteurs à CHAQUE frappe
     * débouncée, et un COUNT filtré sur le stock coûte 150–350 ms (1,2 s en recherche texte ; mesuré
     * sur 4,3 M de lignes, en août 2026).
     * Une clé par jeu de filtres, impossible à lister : la génération du stock la périme.
     */
    public static function carteActivesCount(array $filters): string
    {
        return 'carte.actives_count.v1.g'.self::generationStock().'.'.md5(serialize($filters));
    }

    // ── Module « Entreprises actives » — stock SIRENE ────────────────────────────────────
    // Le contenu ne change qu'au chargement mensuel du fichier de l'INSEE, d'où un TTL de 24 h.

    const ENTREPRISES_ACTIVES_TOTAL = 'entreprises_actives.total.v1';

    const ENTREPRISES_ACTIVES_FAMILLES = 'entreprises_actives.familles.v2';

    const ENTREPRISES_ACTIVES_DEPARTEMENTS = 'entreprises_actives.departements.v1';

    /** Clés fixes du stock, oubliées à chaque changement de génération : seule liste qui les nomme. */
    const STOCK_SIRENE = [
        self::ENTREPRISES_ACTIVES_TOTAL,
        self::ENTREPRISES_ACTIVES_FAMILLES,
        self::ENTREPRISES_ACTIVES_DEPARTEMENTS,
    ];

    /** Génération du stock, portée par les clés qu'on ne peut pas lister (`carteActivesCount`). */
    const GENERATION_STOCK = 'stock_sirene.generation';

    public static function generationStock(): int
    {
        return (int) Cache::get(self::GENERATION_STOCK, 1);
    }

    /** Après un chargement du stock : périme les clés à génération et oublie celles de `STOCK_SIRENE`. */
    public static function changerGenerationStock(): void
    {
        Cache::forever(self::GENERATION_STOCK, self::generationStock() + 1);

        foreach (self::STOCK_SIRENE as $cle) {
            Cache::forget($cle);
        }
    }

    /** Génération des scores : incrémentée par chaque écriture du domaine `Scores`, elle périme les clés des pages qui les lisent. */
    const GENERATION_SCORES = 'scores.generation';

    public static function generationScores(): int
    {
        return (int) Cache::get(self::GENERATION_SCORES, 1);
    }

    public static function changerGenerationScores(): void
    {
        Cache::forever(self::GENERATION_SCORES, self::generationScores() + 1);
    }

    /** Les écrans lisent des agrégats de scores, de valorisations et de la marque « fragile » mis en cache : une écriture de l'un d'eux les périme. */
    public static function perimerLesScores(): void
    {
        self::changerGenerationScores();
        Cache::deleteMultiple(self::ALL_SCORE_DEPENDENT);
    }

    // ⚠️ Bump collectif du 19/08/2026 (ADR-008) : les clés ci-dessous portent le slug de famille
    //    BRUT, l'expansion ayant lieu à l'intérieur de la méthode cachée. `restauration` et
    //    `commerce_distribution` ne s'étendent plus — même clé, valeur différente, TTL jusqu'à 26 h.
    //    Concernées : les 8 clés qui embarquent un `md5($famille)`, plus `cessionsAnalyse`.
    //    Pas `carteActivesCount` ni `cessionsSecteurs` : la première reçoit la liste DÉJÀ résolue
    //    (son md5 change seul), la seconde ignore délibérément la famille.

    // ── Module Vendeur ───────────────────────────────────────────────────────────────────
    // Les 7 premières lisent les scores : elles portent la génération des scores, qu'une écriture
    // du domaine `Scores` change, et `vendeur:warm` les recrée après la chaîne de nuit (ADR-016).

    public static function vendeurStats(): string
    {
        return 'vendeur.stats.v7.g'.self::generationScores();
    }

    public static function vendeurFamilles(): string
    {
        return 'vendeur.familles.v5.g'.self::generationScores();
    }

    public static function vendeurDepartements(): string
    {
        return 'vendeur.departements.v5.g'.self::generationScores();
    }

    public static function vendeurTop(int $limit): string
    {
        return "vendeur.top_{$limit}.v5.g".self::generationScores();
    }

    public static function vendeurAnalyse(string $famille): string
    {
        return 'vendeur.analyse.v9.g'.self::generationScores().'.'.md5($famille);
    }

    public static function vendeurCarteGeo(string $famille): string
    {
        return 'vendeur.carte_geo.v7.g'.self::generationScores().'.'.md5($famille);
    }

    public static function vendeurSignauxMensuel(int $months, string $famille): string
    {
        return 'vendeur.signaux_mensuel.v6.g'.self::generationScores().'.'.$months.'.'.md5($famille);
    }

    /** Markers vendeurs de la carte — payload dépendant du jeu de départements demandé. */
    public static function vendeurCompaniesMap(array $departments): string
    {
        return 'vendeur.companies_map.v3.'.md5(implode(',', array_map('strval', $departments)));
    }

    const VENDEUR_LISTINGS_STATS = 'vendeur.listings_stats.v1';

    const VENDEUR_LISTINGS_MAP = 'vendeur.listings_map.v3';

    const VENDEUR_LISTINGS_MAP_ITEMS = 'vendeur.listings_map_items.v4';

    const VENDEUR_LISTING_ACTIVE_SIREN_COUNT = 'vendeur.listing_active_siren_count.v1';

    const VENDEUR_PATRIMONIAL_COUNT = 'vendeur.patrimonial_count.v1';

    const VENDEUR_PLAN_CESSION_SIRENS = 'vendeur.plan_cession_sirens.v1';

    const VENDEUR_PLAN_CESSION_BY_DEPT = 'vendeur.plan_cession_by_dept.v2';

    const VENDEUR_ANNONCES_BASE = 'vendeur.annonces_base.v2';

    const MA_NEWS_STATS = 'ma_news.stats.v1';

    // ── Module Cessions ──────────────────────────────────────────────────────────────────
    // Les 6 premières sont purgées par `cessions:warm-marche` (après la chaîne de nuit).

    const CESSIONS_COMPARAISON_YEARS = 'module_cessions_comparaison_years.v4';

    const CESSIONS_COMPARAISON_ALLYEARS = 'module_cessions_comparaison_allyears.v4';

    public static function cessionsSynthese(int $year): string
    {
        return "module_cessions_synthese.v4.{$year}";
    }

    public static function cessionsSyntheseCarte(int $year): string
    {
        return "module_cessions_synthese_carte.v4.{$year}";
    }

    public static function cessionsComparaisonPair(int $yearA, int $yearB): string
    {
        return "module_cessions_comparaison_pair.v4.{$yearA}_{$yearB}";
    }

    public static function cessionsTopAcquereursVolume(int $year, int $top): string
    {
        return "module_cessions_top_acquereurs_volume.v2.{$year}_{$top}";
    }

    /**
     * Page Analyse Sectorielle — réchauffée par `cessions:warm-analyse`.
     * ⚠️ Bumper la version dès que la STRUCTURE du tableau caché change, sinon un cache périmé
     * fait crasher la destructuration côté appelant. Filtres déjà normalisés par
     * `CessionsRepository::normalizeAnalyseFilters()` — sans quoi le md5 diverge du warm.
     */
    public static function cessionsAnalyse(array $normalizedFilters): string
    {
        return 'analyse_sectorielle.v12.'.md5(serialize($normalizedFilters));
    }

    /**
     * Panneau « Top secteurs » — clé DÉLIBÉRÉMENT privée de `famille`.
     *
     * ⚠️ `getSecteurs()` passe par `buildBaseQuery()`, qui ne lit PAS `famille` : son résultat est
     *    rigoureusement identique pour les 25 secteurs (vérifié par md5 sur `logiciel_it`,
     *    `btp_construction` et l'absence de filtre). Le garder dans la clé de la page le faisait
     *    recalculer 25 fois par année pour le même tableau — 30,9 s des 46,9 s mesurées.
     *    Le partager fait aussi profiter les vues filtrées du réchauffage, qui ne couvre que les
     *    vues sans filtre.
     */
    public static function cessionsSecteurs(array $normalizedFilters): string
    {
        unset($normalizedFilters['famille']);

        return 'analyse_secteurs.v1.'.md5(serialize($normalizedFilters));
    }

    public static function cessionsNafCodes(int|string $yearKey, ?string $famille, ?string $cessionType, int $top): string
    {
        return "naf_codes_v3_{$yearKey}_".md5((string) $famille.($cessionType ? ('_ct_'.$cessionType) : ''))."_{$top}";
    }

    public static function cessionsAgeDirigeants(int|string $yearKey, ?string $famille, ?string $cessionType): string
    {
        return "age_dirigeants_v3_{$yearKey}_".md5((string) $famille.($cessionType ? '_ct_'.$cessionType : ''));
    }

    public static function cessionsSignaux(int|string $year, ?string $famille): string
    {
        return "signaux_precession_v6_{$year}_".md5((string) $famille);
    }

    public static function cessionsAcquereurs(int|string $year, ?string $famille, ?string $cessionType, int $top): string
    {
        return "acquereurs_v4_{$year}_".md5((string) $famille.($cessionType ? ('_ct_'.$cessionType) : ''))."_{$top}";
    }

    public static function cessionsStats(int $year): string
    {
        return "module_cessions_stats_{$year}";
    }

    public static function cessionsMonthly(int $year): string
    {
        return "module_cessions_monthly_{$year}";
    }

    public static function cessionsVueEnsemble(int $year): string
    {
        return "module_cessions_vue_ensemble_{$year}";
    }

    // ── Ensemble à invalider après un recalcul de scores ou valorisations ────────────────

    const ALL_SCORE_DEPENDENT = [
        self::DASHBOARD_STATS,
        self::DASHBOARD_TOP_OPPORTUNITIES,
        self::ANALYTICS_INDEX,
        self::ANALYTICS_TOP_OPPORTUNITIES,
        self::OPPORTUNITIES_STATS,
    ];

    // ── TTL ──────────────────────────────────────────────────────────────────────────────
    // ⚠️ Le TTL d'un cache réchauffé doit dépasser l'intervalle de son cron, sinon il expire
    //    entre deux passages et un utilisateur paie le calcul à froid ; une marge plus large
    //    couvre un passage manqué.

    const TTL_SHORT = 1800;       // 30 min

    const TTL_MEDIUM = 3600;       // 1h

    const DASHBOARD_TTL = 5400;    // 90 min ≥ 3× le cron 30 min — cold path ~1 s (agrégation companies + scores)

    const ANALYTICS_TTL = 5400;    // 90 min ≥ 3× le cron 30 min — cold path ~2,3 s (getGeographicData ~850 ms + timeline)

    const CARTE_TTL = 5400;    // 90 min ≥ 3× le cron 30 min — cold path ~1 s (opportunités + vendeurs)

    /** 26 h > l'intervalle (24 h au plus) de `vendeur:warm`, lancé après la chaîne de nuit — cold path jusqu'à ~96 s. */
    const VENDEUR_REBUILD_TTL = 93600;

    /** Stock SIRENE — miroir de `SireneRepository::CACHE_TTL` (qui garde le sien, ses clés lui appartenant). */
    const ENTREPRISES_ACTIVES_TTL = 86400;  // 24 h

    // ── Cookie ───────────────────────────────────────────────────────────────────────────

    const VISITOR_COOKIE_TTL_MINUTES = 129600; // 60 * 24 * 90 = 90 jours en minutes
}
