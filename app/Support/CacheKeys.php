<?php

namespace App\Support;

final class CacheKeys
{
    // Clés nommées

    const DASHBOARD_STATS             = 'dashboard.stats'; // TTL DASHBOARD_TTL — réchauffé par dashboard:warm toutes les 30 min (OPT-R1)
    const DASHBOARD_TOP_OPPORTUNITIES = 'dashboard.top_opportunities_v2'; // idem (OPT-R1)
    const ANALYTICS_INDEX             = 'analytics.index'; // TTL ANALYTICS_TTL — réchauffé par analytics:warm toutes les 30 min (OPT-R2)
    const ANALYTICS_TOP_OPPORTUNITIES = 'analytics.top_opportunities_v2'; // idem (OPT-R2)
    const ANALYTICS_TIMELINE_PREFIX   = 'analytics.timeline.v1.'; // suffixé par months (6/12/24) — réchauffé par analytics:warm (OPT-R2)
    const OPPORTUNITIES_STATS         = 'opportunities.stats';
    const ADMIN_STATUS_AGGREGATES     = 'admin.status.aggregates'; // TTL 600s — AdminStatusService::AGGREGATES_TTL, réchauffé par admin:warm-status (OPT-A1)

    // Carte d'accueil (/) — couches opportunités + vendeurs agrégées par (département × famille).
    // Réchauffage optionnel via une tâche planifiée dédiée. TTL CARTE_TTL ≥ 3× l'intervalle.
    const CARTE_OPPORTUNITES          = 'carte.opportunites_dept_famille.v3'; // v2: toutes les reprises (is_target) · v3: + compteurs par tranche de fraîcheur (7/30/90/365j)
    const CARTE_VENDEURS              = 'carte.vendeurs_dept_famille.v2';     // v2: + compteurs par tranche de fraîcheur (7/30/90/365j)
    // Date de la donnée la plus récente de chaque couche — affichée sous le filtre « Fraîcheur »,
    // qui sinon ne dit pas sur quel stock il porte (les 3 couches n'avancent pas au même rythme).
    const CARTE_FRESHNESS_REPRISES    = 'carte.freshness_reprises.v1'; // MAX(procedure_date) sur is_target — ~30 ms, seule des 3 à coûter
    const CARTE_FRESHNESS_VENDEUR     = 'carte.freshness_vendeur.v1';  // MAX(dernier_signal) + MAX(date_publication) — <1 ms

    // Module « Entreprises actives » — table de référence SIRENE (~4,3 M de lignes).
    // Le contenu ne change qu'à l'import mensuel du stock INSEE : ces valeurs sont
    // stables entre deux imports, d'où un TTL long. `ENTREPRISES_ACTIVES_TOTAL` évite
    // un COUNT(*) sur 4,3 M de lignes à chaque chargement de la vue non filtrée.
    const ENTREPRISES_ACTIVES_TOTAL       = 'entreprises_actives.total.v1';
    const ENTREPRISES_ACTIVES_FAMILLES    = 'entreprises_actives.familles.v1';
    const ENTREPRISES_ACTIVES_DEPARTEMENTS = 'entreprises_actives.departements.v1';

    // Compteur de la source « Marché » sur le tableau de la carte d'accueil — suffixé par le md5
    // du jeu de filtres (`CarteController::layerCount`).
    // ⚠️ Ce cache n'est pas un confort : le tableau demande ses compteurs à CHAQUE frappe débouncée,
    // et un COUNT filtré sur 4,3 M de lignes coûte 150–350 ms (1,2 s en recherche texte). Sans lui,
    // la 4ᵉ source ferait payer ce prix à chaque interaction, y compris quand elle est décochée.
    const CARTE_ACTIVES_COUNT_PREFIX      = 'carte.actives_count.v1.';

    // Ensemble à invalider après un recalcul de scores ou valorisations

    const ALL_SCORE_DEPENDENT = [
        self::DASHBOARD_STATS,
        self::DASHBOARD_TOP_OPPORTUNITIES,
        self::ANALYTICS_INDEX,
        self::ANALYTICS_TOP_OPPORTUNITIES,
        self::OPPORTUNITIES_STATS,
    ];

    // TTL

    const TTL_SHORT  = 1800;       // 30 min
    const TTL_MEDIUM = 3600;       // 1h

    // Dashboard (/) — OPT-R1 : réchauffé hors requête HTTP par `dashboard:warm` (cron 30 min).
    // TTL ≥ 3× l'intervalle de réchauffage (90 min ≥ 3×30 min) → survit à un cycle de warm manqué,
    // le cold path (~1 s d'agrégation companies + scores) ne s'exécute jamais dans une requête utilisateur.
    const DASHBOARD_TTL = 5400;    // 90 min

    // Analytics (/analytics) — OPT-R2 : réchauffé hors requête HTTP par `analytics:warm` (cron 30 min).
    // TTL ≥ 3× l'intervalle de réchauffage (90 min ≥ 3×30 min) → survit à un cycle de warm manqué,
    // le cold path (~2,3 s : getGeographicData ~850 ms + getTopNafCodes + timeline) ne s'exécute
    // jamais dans une requête utilisateur. Couvre ANALYTICS_INDEX + ANALYTICS_TOP_OPPORTUNITIES +
    // les 3 vues timeline (6/12/24).
    const ANALYTICS_TTL = 5400;    // 90 min

    // Carte d'accueil (/) — OPT : réchauffage possible hors requête HTTP via tâche planifiée dédiée.
    // TTL ≥ 3× l'intervalle (90 min ≥ 3×30 min) pour amortir un warm manqué ; cold path :
    // agrégation opportunités ~850 ms + vendeurs GROUP BY.
    const CARTE_TTL = 5400;        // 90 min

    // Stock SIRENE — le contenu ne change qu'à l'import mensuel, d'où un TTL de 24 h.
    // Miroir de `SireneRepository::CACHE_TTL` (qui garde le sien, ses clés lui appartenant).
    const ENTREPRISES_ACTIVES_TTL = 86400;  // 24 h

    // Cookie

    const VISITOR_COOKIE_TTL_MINUTES = 129600; // 60 * 24 * 90 = 90 jours en minutes
}
