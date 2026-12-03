<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Cache\Concerns;

use Illuminate\Support\Facades\Cache;

/**
 * @phpstan-type TRemotePrefixList = array{prefixes: list<string>, refresh_after: int}
 */
trait CachesRemoteState
{
    /**
     * Seconds the outage marker lives when misses are not cached, so an outage still costs one request per window.
     */
    protected const REMOTE_OUTAGE_FLOOR_SECONDS = 60;

    /**
     * Reads the prefix list the remote hosts last returned, or null when none is cached or the entry is malformed.
     *
     * @return TRemotePrefixList|null
     */
    public function getRemotePrefixList(string $hostsToken): ?array
    {
        $data = Cache::store($this->store)->get($this->remoteStateKey($hostsToken, 'prefixes'));
        $stored = is_array($data) ? ($data['prefixes'] ?? null) : null;
        $refreshAfter = is_array($data) ? ($data['refresh_after'] ?? null) : null;

        if (! is_array($stored) || ! array_is_list($stored) || ! is_int($refreshAfter)) {
            return null;
        }

        $prefixes = [];

        foreach ($stored as $prefix) {
            if (! is_string($prefix)) {
                return null;
            }

            $prefixes[] = $prefix;
        }

        return ['prefixes' => $prefixes, 'refresh_after' => $refreshAfter];
    }

    /**
     * Stores the remote prefix list with the time after which it should be fetched again.
     *
     * Kept forever, not for a TTL, so the last good list outlives a failed refresh.
     *
     * @param  list<string>  $prefixes
     */
    public function setRemotePrefixList(string $hostsToken, array $prefixes, int $refreshAfter): void
    {
        Cache::store($this->store)->forever(
            $this->remoteStateKey($hostsToken, 'prefixes'),
            ['prefixes' => $prefixes, 'refresh_after' => $refreshAfter],
        );
    }

    /**
     * Whether every remote host failed recently enough that lookups should not ask them again yet.
     */
    public function remoteHostsUnavailable(string $hostsToken): bool
    {
        return Cache::store($this->store)->get($this->remoteStateKey($hostsToken, 'unavailable')) === true;
    }

    /**
     * Marks the remote hosts as down for the outage window.
     */
    public function markRemoteHostsUnavailable(string $hostsToken): void
    {
        $key = $this->remoteStateKey($hostsToken, 'unavailable');

        Cache::store($this->store)->put($key, true, $this->remoteOutageSeconds());
    }

    /**
     * Seconds the remote hosts are left alone after they all fail: `not_found_cache_ttl`, or a floor when that is 0.
     */
    public function remoteOutageSeconds(): int
    {
        $missTtl = $this->ttlSeconds('iconify-api.not_found_cache_ttl', 300);

        return $missTtl > 0 ? $missTtl : self::REMOTE_OUTAGE_FLOOR_SECONDS;
    }

    /**
     * Builds a key for remote state shared by every remote set on one host list.
     *
     * A set's keys carry an `icon:` or `meta:` segment after the token, so a set named `remote` never reaches these.
     */
    protected function remoteStateKey(string $hostsToken, string $name): string
    {
        return $this->boundedKey("{$this->cachePrefix}:remote:{$hostsToken}:{$name}");
    }
}
