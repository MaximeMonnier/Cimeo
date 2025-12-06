<?php

namespace App\Http\Integrations\Insee;

use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;
use Saloon\CachePlugin\Traits\HasCaching;
use Saloon\CachePlugin\Contracts\Cacheable;
use Saloon\CachePlugin\Contracts\Driver;
use Saloon\CachePlugin\Drivers\LaravelCacheDriver;


class InseeConnector extends Connector implements Cacheable
{
    use AcceptsJson;
    use HasCaching;

    public function resolveCacheDriver(): Driver
    {
        $store = app('cache')->store();
        return new LaravelCacheDriver($store);
    }

    public function cacheExpiryInSeconds(): int
    {
        return 86400;
    }

    public function resolveBaseUrl(): string
    {
        return 'https://api.insee.fr/api-sirene/3.11';
    }

    protected function defaultHeaders(): array
    {
        return [
            'X-INSEE-Api-Key-Integration' => env('INSEE_API_KEY'),
            'Accept' => 'application/json',
        ];
    }

    /**
     * Default HTTP client options
     */
    protected function defaultConfig(): array
    {
        return [
            'timeout' => 30,          // 30 secondes max par requête
            'connect_timeout' => 10,  // 10 secondes pour se connecter
        ];
    }
}
