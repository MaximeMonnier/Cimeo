<?php

namespace App\Http\Controllers\Concerns;

use App\Support\CacheKeys;
use Illuminate\Support\Str;

trait HandlesVisitorCookie
{
    private const VISITOR_COOKIE_NAME = 'ma_visitor_id';

    /**
     * Identifiant visiteur SANS en créer un — null si le cookie n'existe pas encore.
     *
     * ⚠️ À utiliser en LECTURE (« ce visiteur a-t-il des données à afficher ? »).
     * `getVisitorId()` pose un cookie : l'appeler au chargement d'une page publique en
     * poserait un à tout le monde, y compris à qui ne sauvegardera jamais rien. Le cookie
     * n'est créé qu'au premier ÉCRIT (favori, recherche enregistrée).
     */
    private function peekVisitorId(): ?string
    {
        return request()->cookie(self::VISITOR_COOKIE_NAME);
    }

    /**
     * Retourne un identifiant visiteur persistant via cookie (90 jours), en le créant au besoin.
     * TODO: remplacer par auth utilisateur (Phase 3 — voir CLAUDE.md section 9)
     */
    private function getVisitorId(): string
    {
        $cookieName = self::VISITOR_COOKIE_NAME;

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
