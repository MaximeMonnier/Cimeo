<?php

namespace App\Domaines\Commun\AppelsExternes;

use App\Support\CacheKeys;
use Illuminate\Support\Facades\Cache;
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
    public const MOTIF_APPELS_COUPES = 'appels coupés dans cet environnement (APPELS_EXTERNES_ACTIFS)';

    /**
     * @param  bool|null  $enConsole  null : lu sur l'application ; forcé par les tests
     */
    public function __construct(private readonly ?bool $enConsole = null) {}

    /**
     * Faux hors production : le développement partage les clés et les quotas de la production (#481).
     */
    public static function appelsActifs(): bool
    {
        return (bool) config('appels_externes.actifs');
    }

    /**
     * Limite du service, et celle de son frontal s'il en déclare un.
     *
     * @param  array{par_minute: int, envois: int, pause_ms: int, espacement_ms?: int, pause_refus_ms?: int, frontal?: string}  $declaration
     * @return non-empty-array<string, array{par_minute: int, espacement_ms?: int}>
     */
    public static function limites(string $service, array $declaration): array
    {
        $limites = [$service => [
            'par_minute' => $declaration['par_minute'],
            'espacement_ms' => (int) ($declaration['espacement_ms'] ?? 0),
        ]];

        if (isset($declaration['frontal'])) {
            $frontal = config("appels_externes.frontaux.{$declaration['frontal']}");
            $limites["frontal:{$declaration['frontal']}"] = [
                'par_minute' => (int) $frontal['par_minute'],
                'espacement_ms' => (int) ($frontal['espacement_ms'] ?? 0),
            ];
        }

        return $limites;
    }

    /**
     * L'appel n'est compté qu'une fois toutes ses limites libres, et dans chacune.
     *
     * @param  non-empty-array<string, array{par_minute: int, espacement_ms?: int}>  $limites  sous le nom de chaque limite
     * @return bool faux : une limite ne se libère pas dans l'attente permise, rien n'est compté
     */
    public function attendre(array $limites): bool
    {
        $permiseMs = $this->attentePermise() === null ? null : $this->attentePermise() * 1000;
        $attenduMs = 0;

        while (($pauseMs = $this->pauseMinuteMs($limites)) > 0) {
            if ($permiseMs !== null && $attenduMs + $pauseMs > $permiseMs) {
                return false;
            }

            Sleep::for($pauseMs)->milliseconds();
            $attenduMs += $pauseMs;
        }

        // Pris une fois, après la minute : un délai de moins d'une seconde n'a pas à se recompter.
        $espacementMs = $this->pauseEspacementMs($limites);

        if ($espacementMs > 0) {
            if ($permiseMs !== null && $attenduMs + $espacementMs > $permiseMs) {
                return false;
            }

            Sleep::for($espacementMs)->milliseconds();
        }

        $maintenant = self::maintenantMs();

        foreach ($limites as $nom => $limite) {
            RateLimiter::hit(self::cle($nom), 60);

            if (($limite['espacement_ms'] ?? 0) > 0) {
                Cache::put(CacheKeys::dernierAppelExterne($nom), $maintenant, 60);
            }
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
     * @param  array<string, array{par_minute: int, espacement_ms?: int}>  $limites
     * @return int millisecondes avant que la plus longue des limites par minute atteintes se libère ; 0 : aucune
     */
    private function pauseMinuteMs(array $limites): int
    {
        $pause = 0;

        foreach ($limites as $nom => $limite) {
            if (RateLimiter::tooManyAttempts(self::cle($nom), $limite['par_minute'])) {
                $pause = max($pause, 1000 * max(1, RateLimiter::availableIn(self::cle($nom))));
            }
        }

        return $pause;
    }

    /**
     * Le plafond par minute ne dit rien du débit par seconde : une limite qui porte
     * `espacement_ms` sépare aussi deux envois d'au moins ce délai, rafale comprise.
     *
     * @param  array<string, array{par_minute: int, espacement_ms?: int}>  $limites
     * @return int millisecondes qui restent avant le prochain envoi permis ; 0 : aucun délai
     */
    private function pauseEspacementMs(array $limites): int
    {
        $pause = 0;
        $maintenant = self::maintenantMs();

        foreach ($limites as $nom => $limite) {
            $espacement = $limite['espacement_ms'] ?? 0;
            $dernier = $espacement > 0 ? Cache::get(CacheKeys::dernierAppelExterne($nom)) : null;

            if (is_int($dernier)) {
                $pause = max($pause, $dernier + $espacement - $maintenant);
            }
        }

        return $pause;
    }

    private static function maintenantMs(): int
    {
        return (int) now()->getPreciseTimestamp(3);
    }

    private static function cle(string $nom): string
    {
        return "appels-externes:{$nom}";
    }
}
