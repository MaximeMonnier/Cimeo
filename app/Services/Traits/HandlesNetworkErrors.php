<?php

namespace App\Services\Traits;

/**
 * Détecte les erreurs réseau courantes (DNS, connexion, timeout).
 *
 * Utilisé par les services d'enrichissement pour décider si une exception
 * est due au réseau (retryable) ou à une erreur applicative (non-retryable).
 */
trait HandlesNetworkErrors
{
    /**
     * Vérifie si l'exception est liée au réseau (DNS, refus de connexion, timeout).
     *
     * Ces erreurs sont généralement transitoires et justifient un retry.
     * Les erreurs HTTP (4xx/5xx) ne sont PAS des erreurs réseau.
     */
    protected function isNetworkError(\Throwable $e): bool
    {
        $message = strtolower($e->getMessage());

        return str_contains($message, 'could not resolve host')
            || str_contains($message, 'connection refused')
            || str_contains($message, 'connection timed out')
            || str_contains($message, 'network is unreachable')
            || str_contains($message, 'curl error 6')   // CURLE_COULDNT_RESOLVE_HOST
            || str_contains($message, 'curl error 7')   // CURLE_COULDNT_CONNECT
            || str_contains($message, 'curl error 28'); // CURLE_OPERATION_TIMEDOUT
    }
}
