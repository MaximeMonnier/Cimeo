<?php

namespace App\Http\Integrations\Dila;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;

/**
 * Connecteur Saloon pour l'API DILA / Legifrance (PISTE)
 *
 * Auth  : OAuth2 client_credentials — token mis en cache 55 min
 * URL   : https://api.piste.gouv.fr/dila/legifrance/lf-engine-app
 * Token : https://oauth.piste.gouv.fr/api/oauth/token (prod)
 *         https://sandbox-oauth.piste.gouv.fr/api/oauth/token (sandbox)
 *
 * Note : la récupération du token utilise Http facade (pas Saloon)
 * car l'URL OAuth2 est distincte de l'API principale.
 */
class DilaConnector extends Connector
{
    use AcceptsJson;

    protected const BASE_URL          = 'https://api.piste.gouv.fr/dila/legifrance/lf-engine-app';
    protected const TOKEN_CACHE_KEY   = 'dila_oauth_token';
    protected const TOKEN_TTL_SECONDS = 3300; // 55 min (tokens PISTE valides 1h, 5 min de marge)

    public function resolveBaseUrl(): string
    {
        return self::BASE_URL;
    }

    protected function defaultHeaders(): array
    {
        return [
            'Accept'        => 'application/json',
            'Content-Type'  => 'application/json',
            'Authorization' => 'Bearer ' . $this->getAccessToken(),
        ];
    }

    protected function defaultConfig(): array
    {
        return [
            'timeout'         => 30,
            'connect_timeout' => 10,
        ];
    }

    /**
     * Retourne un access token OAuth2 valide, depuis le cache ou en effectuant
     * une nouvelle demande client_credentials.
     *
     * @throws \RuntimeException si l'authentification échoue
     */
    public function getAccessToken(): string
    {
        return Cache::remember(self::TOKEN_CACHE_KEY, self::TOKEN_TTL_SECONDS, function () {
            $tokenUrl = config(
                'services.dila.oauth_url',
                'https://oauth.piste.gouv.fr/api/oauth/token'
            );

            $response = Http::timeout(15)
                ->asForm()
                ->post($tokenUrl, [
                    'grant_type'    => 'client_credentials',
                    'client_id'     => config('services.dila.client_id'),
                    'client_secret' => config('services.dila.client_secret'),
                    'scope'         => 'openid',
                ]);

            if (!$response->successful()) {
                throw new \RuntimeException(
                    "Échec authentification DILA/PISTE (HTTP {$response->status()}): {$response->body()}"
                );
            }

            $token = $response->json('access_token');

            if (empty($token)) {
                throw new \RuntimeException('DILA: access_token vide dans la réponse OAuth2.');
            }

            return $token;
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
