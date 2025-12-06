<?php

namespace App\Http\Integrations\Bodacc;

use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;
use Saloon\CachePlugin\Traits\HasCaching;
use Saloon\CachePlugin\Contracts\Cacheable;
use Saloon\CachePlugin\Contracts\Driver;
use Saloon\CachePlugin\Drivers\LaravelCacheDriver;

class BodaccConnector extends Connector implements Cacheable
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

    /**
     * The Base URL of the API
     */
    public function resolveBaseUrl(): string
    {
        return 'https://bodacc-datadila.opendatasoft.com/api/';
    }

    /**
     * Default headers for every request
     */
    protected function defaultHeaders(): array
    {
        return [];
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
