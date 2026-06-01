<?php

namespace App\Support;

final class CacheKeys
{
    // ── Clés nommées ──────────────────────────────────────────────────────────

    const DASHBOARD_STATS             = 'dashboard.stats';
    const DASHBOARD_TOP_OPPORTUNITIES = 'dashboard.top_opportunities_v2';
    const ANALYTICS_INDEX             = 'analytics.index';
    const ANALYTICS_TOP_OPPORTUNITIES = 'analytics.top_opportunities_v2';
    const OPPORTUNITIES_STATS         = 'opportunities.stats';
    const ADMIN_STATUS_AGGREGATES     = 'admin.status.aggregates'; // TTL 600s — AdminStatusService::AGGREGATES_TTL, réchauffé par admin:warm-status (OPT-A1)

    // ── Ensemble à invalider après un recalcul de scores ou valorisations ─────

    const ALL_SCORE_DEPENDENT = [
        self::DASHBOARD_STATS,
        self::DASHBOARD_TOP_OPPORTUNITIES,
        self::ANALYTICS_INDEX,
        self::ANALYTICS_TOP_OPPORTUNITIES,
        self::OPPORTUNITIES_STATS,
    ];

    // ── TTL ───────────────────────────────────────────────────────────────────

    const TTL_SHORT  = 1800;       // 30 min
    const TTL_MEDIUM = 3600;       // 1h

    // ── Cookie ────────────────────────────────────────────────────────────────

    const VISITOR_COOKIE_TTL_MINUTES = 129600; // 60 * 24 * 90 = 90 jours en minutes
}
