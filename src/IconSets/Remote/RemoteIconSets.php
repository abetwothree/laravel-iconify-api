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
 * @phpstan-import-type TFoundIcons from IconFinderContract
 * @phpstan-import-type TIconSetData from IconFinderContract
 * @phpstan-import-type TIconSetInfoSummary from IconSetInfoSummaryFinderContract
 *
 * @phpstan-type TRemoteFetch = array{data: TIconSetData, summary: TIconSetInfoSummary}
 */
class RemoteIconSets
{
    /**
     * Seconds a fetched prefix list is used before the hosts are asked for it again.
     */
    public const PREFIX_LIST_LIFETIME = 86400;

    /**
     * Summaries built from this instance's fetches, keyed by prefix, so a request never fetches a set's root twice.
     *
     * @var array<array-key, TIconSetInfoSummary>
     */
    protected array $summaries = [];

    /**
     * Summaries rebuilt from cached icons served by this instance, used only when no real summary can be had.
     *
     * @var array<array-key, TIconSetInfoSummary>
     */
    protected array $fallbackSummaries = [];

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
     * When nothing requested is cached and the hosts cannot serve it, rethrows the caller's exception unchanged.
     *
     * @param  array<int, string>  $icons
     * @return TFoundIcons
     *
     * @throws IconSetNotFoundException When the prefix is unsafe, or no name is cached and none can be fetched.
     */
    public function find(string $prefix, array $icons, IconSetNotFoundException $notFound): array
    {
        if (! IconSetResolver::isSafePrefix($prefix)) {
            throw $notFound;
        }

        $set = $this->config->iconSet($prefix);
        $cached = $this->cache->getIcons($set, $icons);
        $this->rememberFallbackSummary($prefix, $cached['found']);

        if ($cached['not_found'] === []) {
            return $cached['found'];
        }

        $fetched = $this->fetch($prefix, array_values($cached['not_found']));

        if ($fetched === null) {
            if ($cached['found'] === []) {
                throw $notFound;
            }

            // An outage must not take down icons already served, so the rest of the batch reads as missing, uncached.
            return array_replace($cached['found'], $this->unfetched($cached['not_found']));
        }

        $found = $this->iconFinder->findInData($prefix, $fetched['data'], $cached['not_found']);

        // Keyed by the requested names: PHP turns an icon named `24` into an int key, which setIcon() would reject.
        foreach ($cached['not_found'] as $icon) {
            $this->cache->setIcon($set, $icon, $found[$icon]);
        }

        // array_merge() would renumber those int keys.
        return array_replace($cached['found'], $found);
    }

    /**
     * Reads the root summary of a set that no configured source holds, from this request, the cache, then the hosts.
     *
     * When all three fail, a root rebuilt from cached icons this instance served stands in, without `lastModified`.
     *
     * @return TIconSetInfoSummary
     *
     * @throws IconSetNotFoundException When the prefix is unsafe, or no summary can be had and no cached icon was served.
     */
    public function summary(string $prefix, IconSetNotFoundException $notFound): array
    {
        if (! IconSetResolver::isSafePrefix($prefix)) {
            throw $notFound;
        }

        if (isset($this->summaries[$prefix])) {
            return $this->summaries[$prefix];
        }

        $cached = $this->cache->getIconSetInfoSummary($this->config->iconSet($prefix));

        if ($cached !== null) {
            return $cached;
        }

        // A request for no names returns only the set's root, which is all a summary needs.
        $fetched = $this->fetch($prefix, []);

        if ($fetched !== null) {
            return $fetched['summary'];
        }

        return $this->fallbackSummaries[$prefix] ?? throw $notFound;
    }

    /**
     * Remembers a summary built from the root defaults of the first cached icon entry, if any.
     *
     * @param  TFoundIcons  $found
     */
    protected function rememberFallbackSummary(string $prefix, array $found): void
    {
        $entry = reset($found);

        if ($entry === false) {
            return;
        }

        $summary = ['prefix' => $prefix];

        foreach (['left', 'top', 'width', 'height'] as $key) {
            if (isset($entry['defaults'][$key])) {
                $summary[$key] = $entry['defaults'][$key];
            }
        }

        $this->fallbackSummaries[$prefix] = $summary;
    }

    /**
     * Fetches names from the hosts when the outage marker and the prefix list allow it, or returns null.
     *
     * The set's summary from the same response is cached and remembered for summary().
     *
     * @param  list<string>  $names
     * @return TRemoteFetch|null
     */
    protected function fetch(string $prefix, array $names): ?array
    {
        $hostsToken = $this->config->hostsToken();

        if ($this->cache->remoteHostsUnavailable($hostsToken)
            || ! in_array($prefix, $this->listedPrefixes($hostsToken), true)) {
            return null;
        }

        try {
            $result = $this->client->icons($prefix, $names);
        } catch (RemoteHostsUnavailableException $e) {
            $this->cache->markRemoteHostsUnavailable($hostsToken);
            $this->logUnreachable($e);

            return null;
        }

        // Not cached: the prefix list already keeps made-up prefixes away from the hosts.
        if ($result === null) {
            return null;
        }

        $summary = IconSetInfoSummaryFinder::summarize($prefix, $result['data']);
        $this->summaries[$prefix] = $summary;
        $this->cache->setIconSetInfoSummary($this->config->iconSet($prefix), $summary);

        Log::warning(
            "Icon set \"{$prefix}\" was loaded from {$result['host']} because no configured source holds it. "
            ."Install it, for example with composer require iconify-set/{$prefix}.",
            ['prefix' => $prefix, 'host' => $result['host']],
        );

        return ['data' => $result['data'], 'summary' => $summary];
    }

    /**
     * Lists the prefixes the hosts serve, fetching the list when none is cached or the cached one is due.
     *
     * A failed refresh keeps the old list and retries after the outage window, without marking the hosts down.
     * A failed first fetch, with no list cached, marks the hosts down and returns an empty list.
     *
     * @return list<string>
     */
    protected function listedPrefixes(string $hostsToken): array
    {
        $list = $this->cache->getRemotePrefixList($hostsToken);
        $now = now()->getTimestamp();

        if ($list !== null && $list['refresh_after'] > $now) {
            return $list['prefixes'];
        }

        try {
            $prefixes = $this->client->prefixes();
        } catch (RemoteHostsUnavailableException $e) {
            $this->logUnreachable($e);

            if ($list === null) {
                $this->cache->markRemoteHostsUnavailable($hostsToken);

                return [];
            }

            // Read after the failed request: a slow failure must not push the retry time into the past.
            $retryAt = now()->getTimestamp() + $this->cache->remoteOutageSeconds();
            $this->cache->setRemotePrefixList($hostsToken, $list['prefixes'], $retryAt);

            return $list['prefixes'];
        }

        $this->cache->setRemotePrefixList($hostsToken, $prefixes, now()->getTimestamp() + self::PREFIX_LIST_LIFETIME);

        return $prefixes;
    }

    /**
     * Builds a not-found entry for each name the hosts could not be asked for.
     *
     * @param  array<int, string>  $icons
     * @return TFoundIcons
     */
    protected function unfetched(array $icons): array
    {
        $entries = [];

        foreach ($icons as $icon) {
            $entries[$icon] = ['icons' => [], 'aliases' => [], 'not_found' => [$icon]];
        }

        return $entries;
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
