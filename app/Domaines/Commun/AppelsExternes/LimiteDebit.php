<?php

namespace App\Domaines\Commun\AppelsExternes;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;

/**
 * Limite de débit d'un service, commune aux process app, scheduler et queue (cache partagé).
 *
 * Une tâche ou un job attend que la limite se libère ; une requête web n'attend qu'au plus
 * `appels_externes.attente_web_max_s` secondes, pour répondre avant le délai de nginx.
 */
final class LimiteDebit
{
    /**
     * @param  bool|null  $enConsole  null : lu sur l'application ; forcé par les tests
     */
    public function __construct(private readonly ?bool $enConsole = null) {}

    /**
     * @return bool faux : la limite ne se libère pas dans l'attente permise, rien n'est compté
     */
    public function attendre(string $service, int $parMinute): bool
    {
        $cle = "appels-externes:{$service}";
        $permise = $this->attentePermise();
        $attendu = 0;

        while (RateLimiter::tooManyAttempts($cle, $parMinute)) {
            $pause = max(1, RateLimiter::availableIn($cle));

            if ($permise !== null && $attendu + $pause > $permise) {
                return false;
            }

            Sleep::for($pause)->seconds();
            $attendu += $pause;
        }

        RateLimiter::hit($cle, 60);

        return true;
    }

    /**
     * @return int|null secondes d'attente permises à chaque attente ; null : sans borne
     */
    public function attentePermise(): ?int
    {
        if ($this->enConsole ?? app()->runningInConsole()) {
            return null;
        }

        return (int) config('appels_externes.attente_web_max_s');
    }
}
