<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Cache\Concerns;

use AbeTwoThree\LaravelIconifyApi\Data\RemotePrefixList;
use Illuminate\Support\Facades\Cache;

trait CachesRemoteState
{
    /**
     * Seconds the outage marker lives when misses are not cached, so an outage still costs one request per window.
     */
    protected const REMOTE_OUTAGE_FLOOR_SECONDS = 60;

    /**
     * Reads the prefix list the remote hosts last returned, or null when none is cached or the entry is malformed.
     */
    public function getRemotePrefixList(string $hostsToken): ?RemotePrefixList
    {
        return RemotePrefixList::fromArray(Cache::store($this->store)->get($this->remoteStateKey($hostsToken, 'prefixes')));
    }

    /**
     * Stores the remote prefix list with the time after which it should be fetched again.
     *
     * Kept forever, not for a TTL, so the last good list outlives a failed refresh.
     */
    public function setRemotePrefixList(string $hostsToken, RemotePrefixList $list): void
    {
        Cache::store($this->store)->forever($this->remoteStateKey($hostsToken, 'prefixes'), $list->toArray());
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
        $missTtl = $this->notFoundTtl();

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
