<?php

namespace Tests\Support\AppelsExternes;

use Saloon\CachePlugin\Contracts\Cacheable;
use Saloon\CachePlugin\Contracts\Driver;
use Saloon\CachePlugin\Drivers\LaravelCacheDriver;
use Saloon\CachePlugin\Traits\HasCaching;
use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;

class ServiceEssaiConnector extends Connector implements Cacheable
{
    use AcceptsJson;
    use HasCaching;

    public function resolveCacheDriver(): Driver
    {
        return new LaravelCacheDriver(app('cache')->store());
    }

    public function cacheExpiryInSeconds(): int
    {
        return 3600;
    }

    public function resolveBaseUrl(): string
    {
        return 'https://service-essai.test';
    }
}
