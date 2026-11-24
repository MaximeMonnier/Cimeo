<?php

namespace App\Domaines\Commun\AppelsExternes;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;

/**
 * Limites de débit des services, communes aux process app, scheduler et queue (cache partagé).
 *
 * Une tâche ou un job attend que chaque limite d'un appel se libère ; une requête web n'attend
 * qu'au plus `appels_externes.attente_web_max_s` secondes, pour répondre avant le délai de nginx.
 */
final class LimiteDebit
{
    /**
     * @param  bool|null  $enConsole  null : lu sur l'application ; forcé par les tests
     */
    public function __construct(private readonly ?bool $enConsole = null) {}

    /**
     * L'appel n'est compté qu'une fois toutes ses limites libres, et dans chacune.
     *
     * @param  non-empty-array<string, int>  $limites  envois par minute, sous le nom de chaque limite
     * @return bool faux : une limite ne se libère pas dans l'attente permise, rien n'est compté
     */
    public function attendre(array $limites): bool
    {
        $permise = $this->attentePermise();
        $attendu = 0;

        while (($pause = $this->pause($limites)) > 0) {
            if ($permise !== null && $attendu + $pause > $permise) {
                return false;
            }

            Sleep::for($pause)->seconds();
            $attendu += $pause;
        }

        foreach (array_keys($limites) as $nom) {
            RateLimiter::hit(self::cle($nom), 60);
        }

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

    /**
     * @param  array<string, int>  $limites
     * @return int secondes avant que la plus longue des limites atteintes se libère ; 0 : aucune
     */
    private function pause(array $limites): int
    {
        $pause = 0;

        foreach ($limites as $nom => $parMinute) {
            if (RateLimiter::tooManyAttempts(self::cle($nom), $parMinute)) {
                $pause = max($pause, 1, RateLimiter::availableIn(self::cle($nom)));
            }
        }

        return $pause;
    }

    private static function cle(string $nom): string
    {
        return "appels-externes:{$nom}";
    }
}
