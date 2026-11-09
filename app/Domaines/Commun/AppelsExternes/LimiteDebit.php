<?php

namespace App\Domaines\Commun\AppelsExternes;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;

/**
 * Limite de débit d'un service, commune aux process app, scheduler et queue (cache partagé).
 */
final class LimiteDebit
{
    public function attendre(string $service, int $parMinute): void
    {
        $cle = "appels-externes:{$service}";

        while (RateLimiter::tooManyAttempts($cle, $parMinute)) {
            Sleep::for(max(1, RateLimiter::availableIn($cle)))->seconds();
        }

        RateLimiter::hit($cle, 60);
    }
}
