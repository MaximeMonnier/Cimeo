<?php

namespace App\Http\Controllers\Concerns;

use App\Support\CacheKeys;
use Illuminate\Support\Str;

trait HandlesVisitorCookie
{
    /**
     * Retourne un identifiant visiteur persistant via cookie (90 jours).
     * TODO: remplacer par auth utilisateur (Phase 3 — voir CLAUDE.md section 9)
     */
    private function getVisitorId(): string
    {
        $cookieName = 'ma_visitor_id';

        if ($visitorId = request()->cookie($cookieName)) {
            return $visitorId;
        }

        $visitorId = Str::uuid()->toString();
        cookie()->queue(
            $cookieName,
            $visitorId,
            CacheKeys::VISITOR_COOKIE_TTL_MINUTES,
            '/',
            null,
            config('session.secure', false),
            true,
            false,
            'lax'
        );

        return $visitorId;
    }
}
