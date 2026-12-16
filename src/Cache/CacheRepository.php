<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Cache;

use AbeTwoThree\LaravelIconifyApi\Cache\Concerns\BoundsCacheKeys;
use AbeTwoThree\LaravelIconifyApi\Cache\Concerns\CacheIconSetInfo;
use AbeTwoThree\LaravelIconifyApi\Cache\Concerns\CacheIconSetInfoSummary;
use AbeTwoThree\LaravelIconifyApi\Cache\Concerns\CachesIcons;
use AbeTwoThree\LaravelIconifyApi\Cache\Concerns\CachesLogMarks;
use AbeTwoThree\LaravelIconifyApi\Cache\Concerns\CachesRemoteState;
use AbeTwoThree\LaravelIconifyApi\Facades\LaravelIconifyApi;
use Illuminate\Support\Facades\Cache;

class CacheRepository
{
    use BoundsCacheKeys;
    use CacheIconSetInfo;
    use CacheIconSetInfoSummary;
    use CachesIcons;
    use CachesLogMarks;
    use CachesRemoteState;

    protected string $cachePrefix;

    protected string $store;

    /**
     * Whether IconFinder drops icons with unsafe bodies, which moves icon keys to their own space.
     */
    protected bool $rejectUnsafeBodies;

    public function __construct()
    {
        $this->store = LaravelIconifyApi::cacheStore();
        $this->cachePrefix = config()->string('iconify-api.cache_key_prefix');
        $this->rejectUnsafeBodies = config()->boolean('iconify-api.reject_unsafe_bodies', false);
    }

    /**
     * Seconds a found entry lives for, or null for forever. Read per call so a config change applies at once.
     */
    protected function foundTtl(): ?int
    {
        if (config('iconify-api.found_cache_ttl', 2592000) === null) {
            return null;
        }

        return $this->ttlSeconds('iconify-api.found_cache_ttl', 2592000);
    }

    /**
     * Seconds a "not found" entry lives for, where 0 means do not cache. Read per call, like foundTtl().
     */
    protected function notFoundTtl(): int
    {
        return $this->ttlSeconds('iconify-api.not_found_cache_ttl', 300);
    }

    /**
     * Reads a TTL setting as whole seconds, never below zero. A non-integer value throws.
     */
    protected function ttlSeconds(string $key, int $default): int
    {
        return max(0, config()->integer($key, $default));
    }

    /**
     * Stores a found entry for the found TTL. A zero TTL stores nothing.
     *
     * @param  array<array-key, mixed>  $value
     */
    protected function putFound(string $key, array $value): void
    {
        $ttl = $this->foundTtl();

        if ($ttl === 0) {
            return;
        }

        Cache::store($this->store)->put($key, $value, $ttl);
    }
}
