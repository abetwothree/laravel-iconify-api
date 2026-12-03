<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\IconSets\Remote;

use AbeTwoThree\LaravelIconifyApi\Cache\CacheRepository;
use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconFinder as IconFinderContract;
use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconSetInfoSummaryFinder as IconSetInfoSummaryFinderContract;
use AbeTwoThree\LaravelIconifyApi\Icons\IconFinder;
use AbeTwoThree\LaravelIconifyApi\Icons\IconSetInfoSummaryFinder;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetNotFoundException;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetResolver;
use Illuminate\Support\Facades\Log;

/**
 * @phpstan-import-type TIconData from IconFinderContract
 * @phpstan-import-type TIconSetData from IconFinderContract
 * @phpstan-import-type TIconSetInfoSummary from IconSetInfoSummaryFinderContract
 */
class RemoteIconSets
{
    /**
     * Seconds a fetched prefix list is used before the hosts are asked for it again.
     */
    public const PREFIX_LIST_LIFETIME = 86400;

    /**
     * Takes the fallback settings, the client that reaches the hosts, the cache, and the finder that reads set data.
     */
    public function __construct(
        protected RemoteFallbackConfig $config,
        protected RemoteIconSetClient $client,
        protected CacheRepository $cache,
        protected IconFinder $iconFinder,
    ) {}

    /**
     * Finds icons of a set that no configured source holds, from the remote cache first, then the hosts.
     *
     * Every path that cannot serve icons rethrows the caller's exception, so a missing set fails as it always has.
     *
     * @param  array<int, string>  $icons
     * @return array<string, TIconData>
     *
     * @throws IconSetNotFoundException When the prefix is unsafe or unlisted, or the hosts are down or lack the set.
     */
    public function find(string $prefix, array $icons, IconSetNotFoundException $notFound): array
    {
        if (! IconSetResolver::isSafePrefix($prefix)) {
            throw $notFound;
        }

        $set = $this->config->iconSet($prefix);
        $cached = $this->cache->getIcons($set, $icons);

        if ($cached['not_found'] === []) {
            return $cached['found'];
        }

        $data = $this->fetch($prefix, array_values($cached['not_found']), $notFound);
        $fetched = $this->iconFinder->findInData($prefix, $data, $cached['not_found']);

        // Keyed by the requested names: PHP turns an icon named `24` into an int key, which setIcon() would reject.
        foreach ($cached['not_found'] as $icon) {
            $this->cache->setIcon($set, $icon, $fetched[$icon]);
        }

        // array_merge() would renumber those int keys.
        return array_replace($cached['found'], $fetched);
    }

    /**
     * Reads the root summary of a set that no configured source holds, from the remote cache first, then the hosts.
     *
     * @return TIconSetInfoSummary
     *
     * @throws IconSetNotFoundException When the prefix is unsafe or unlisted, or the hosts are down or lack the set.
     */
    public function summary(string $prefix, IconSetNotFoundException $notFound): array
    {
        if (! IconSetResolver::isSafePrefix($prefix)) {
            throw $notFound;
        }

        $cached = $this->cache->getIconSetInfoSummary($this->config->iconSet($prefix));

        if ($cached !== null) {
            return $cached;
        }

        // A request for no names returns only the set's root, which is all a summary needs.
        return IconSetInfoSummaryFinder::summarize($prefix, $this->fetch($prefix, [], $notFound));
    }

    /**
     * Fetches names from the hosts when the prefix list and the outage marker allow it, and caches the set's summary.
     *
     * @param  list<string>  $names
     * @return TIconSetData
     *
     * @throws IconSetNotFoundException When the prefix is unlisted, or the hosts are down or lack the set.
     */
    protected function fetch(string $prefix, array $names, IconSetNotFoundException $notFound): array
    {
        $hostsToken = $this->config->hostsToken();
        $unavailable = $this->cache->remoteHostsUnavailable($hostsToken);

        if (! in_array($prefix, $this->listedPrefixes($hostsToken, $unavailable, $notFound), true) || $unavailable) {
            throw $notFound;
        }

        try {
            $result = $this->client->icons($prefix, $names);
        } catch (RemoteHostsUnavailableException $e) {
            $this->cache->markRemoteHostsUnavailable($hostsToken);
            $this->logUnreachable($e);

            throw $notFound;
        }

        // Not cached: the prefix list already keeps made-up prefixes away from the hosts.
        if ($result === null) {
            throw $notFound;
        }

        $this->cache->setIconSetInfoSummary(
            $this->config->iconSet($prefix),
            IconSetInfoSummaryFinder::summarize($prefix, $result['data']),
        );

        Log::warning(
            "Icon set \"{$prefix}\" was loaded from {$result['host']} because no configured source holds it. "
            ."Install it, for example with composer require iconify-set/{$prefix}.",
            ['prefix' => $prefix, 'host' => $result['host']],
        );

        return $result['data'];
    }

    /**
     * Lists the prefixes the hosts serve, fetching the list when none is cached or it is due and the hosts are up.
     *
     * A failed refresh keeps the old list and retries after the outage window, without marking the hosts down.
     *
     * @return list<string>
     *
     * @throws IconSetNotFoundException When no list was ever fetched and every host fails.
     */
    protected function listedPrefixes(string $hostsToken, bool $unavailable, IconSetNotFoundException $notFound): array
    {
        $list = $this->cache->getRemotePrefixList($hostsToken);
        $now = now()->getTimestamp();

        if ($unavailable || ($list !== null && $list['refresh_after'] > $now)) {
            return $list['prefixes'] ?? [];
        }

        try {
            $prefixes = $this->client->prefixes();
        } catch (RemoteHostsUnavailableException $e) {
            $this->logUnreachable($e);

            if ($list === null) {
                $this->cache->markRemoteHostsUnavailable($hostsToken);

                throw $notFound;
            }

            $retryAt = $now + $this->cache->remoteOutageSeconds();
            $this->cache->setRemotePrefixList($hostsToken, $list['prefixes'], $retryAt);

            return $list['prefixes'];
        }

        $this->cache->setRemotePrefixList($hostsToken, $prefixes, $now + self::PREFIX_LIST_LIFETIME);

        return $prefixes;
    }

    /**
     * Logs that every host failed, naming the hosts and the last error.
     */
    protected function logUnreachable(RemoteHostsUnavailableException $e): void
    {
        Log::warning('The remote icon fallback could not reach any host.', [
            'hosts' => $e->hosts,
            'error' => $e->getMessage(),
        ]);
    }
}
