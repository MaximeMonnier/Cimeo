<?php

namespace App\Http\Integrations\Inpi;

use App\Exceptions\InpiAuthException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;

/**
 * Connecteur Saloon pour le Registre National des Entreprises (INPI)
 *
 * Auth  : JWT Bearer — POST /api/sso/login → token TTL 24h, mis en cache 23h
 * Quota : 10 000 appels/jour (API + IHM confondus)
 * Délai : 300ms recommandé entre requêtes en batch
 *
 * Note : la récupération initiale du token utilise Http facade (pas Saloon)
 * car c'est un appel de login distinct, non lié aux endpoints de données.
 * Tous les appels aux endpoints /api/companies/* passent par ce connecteur.
 */
class InpiConnector extends Connector
{
    use AcceptsJson;

    protected const BASE_URL         = 'https://registre-national-entreprises.inpi.fr';
    protected const TOKEN_CACHE_KEY  = 'inpi_jwt_token';
    protected const TOKEN_TTL_SECONDS = 82800; // 23h (token valide 24h, 1h de marge)

    public function resolveBaseUrl(): string
    {
        return self::BASE_URL;
    }

    protected function defaultHeaders(): array
    {
        return [
            'Accept'        => 'application/json',
            'Authorization' => 'Bearer ' . $this->getToken(),
        ];
    }

    protected function defaultConfig(): array
    {
        return [
            'timeout'         => 30,
            'connect_timeout' => 10,
            // INPI bloque les connexions IPv6 — forcer IPv4
            'force_ip_resolve' => 'v4',
        ];
    }

    /**
     * Retourne un token JWT valide, depuis le cache ou en se reconnectant.
     *
     * @throws InpiAuthException si les credentials sont incorrects ou si l'API est inaccessible
     */
    public function getToken(): string
    {
        return Cache::remember(self::TOKEN_CACHE_KEY, self::TOKEN_TTL_SECONDS, function () {
            $response = Http::timeout(15)
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->post(self::BASE_URL . '/api/sso/login', [
                    'username' => config('services.inpi.username'),
                    'password' => config('services.inpi.password'),
                ]);

            if (!$response->successful()) {
                throw new InpiAuthException(
                    "Échec d'authentification INPI (HTTP {$response->status()}): {$response->body()}"
                );
            }

            $token = $response->json('token') ?? $response->body();

            if (empty($token)) {
                throw new InpiAuthException('INPI: token vide dans la réponse de login.');
            }

            return trim($token);
        });
    }

    /**
     * Invalide le token en cache (à appeler sur réception d'un 401)
     */
    public function invalidateToken(): void
    {
        Cache::forget(self::TOKEN_CACHE_KEY);
    }
}
