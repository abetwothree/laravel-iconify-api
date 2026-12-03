<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\IconSets\Remote;

use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconFinder;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetResolver;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * @phpstan-import-type TIconSetData from IconFinder
 * @phpstan-import-type TIcons from IconFinder
 * @phpstan-import-type TAliases from IconFinder
 * @phpstan-import-type TNotFound from IconFinder
 *
 * @phpstan-type TRemoteBody = array<array-key, mixed>
 * @phpstan-type TRemoteSet = array{icons: TIcons, aliases?: TAliases, not_found?: TNotFound}
 */
class RemoteIconSetClient
{
    public const MAX_URL_BYTES = 500;

    public const MAX_RESPONSE_BYTES = 5242880;

    /**
     * Creates a client that tries the configured hosts in order.
     */
    public function __construct(protected RemoteFallbackConfig $config) {}

    /**
     * Lists the icon set prefixes the first answering host serves, dropping any that are unsafe.
     *
     * @return list<string>
     *
     * @throws RemoteHostsUnavailableException When every host fails.
     */
    public function prefixes(): array
    {
        $result = $this->fetch('/collections', null, null);
        $body = $result === null ? [] : $result[1];

        $prefixes = [];

        foreach (array_keys($body) as $key) {
            $prefix = (string) $key;

            if (IconSetResolver::isSafePrefix($prefix)) {
                $prefixes[] = $prefix;
            }
        }

        return $prefixes;
    }

    /**
     * Fetches the named icons of a set, batching names so every URL stays short, or null when the set does not exist.
     *
     * Task 4's cache-first layer calls this; the host that answered is returned so it can be recorded.
     *
     * @param  list<string>  $names
     * @return array{host: string, data: TIconSetData}|null
     *
     * @throws RemoteHostsUnavailableException When every host fails.
     */
    public function icons(string $prefix, array $names): ?array
    {
        $path = '/'.rawurlencode($prefix).'.json';
        $merged = null;
        $answeredBy = '';

        foreach ($this->batches($path, $names) as $batch) {
            $result = $this->fetch($path, $batch, $this->hasIconSetShape(...));

            if ($result === null) {
                return null;
            }

            [$host, $body] = $result;

            if (! $this->hasIconSetShape($body)) {
                return null;
            }

            $body['aliases'] ??= [];

            if ($merged === null) {
                $merged = $body;
                $answeredBy = $host;

                continue;
            }

            $merged['icons'] = [...$merged['icons'], ...$body['icons']];
            $merged['aliases'] = [...$merged['aliases'], ...$body['aliases']];

            if (isset($body['not_found'])) {
                $merged['not_found'] = [...($merged['not_found'] ?? []), ...$body['not_found']];
            }
        }

        if ($merged === null) {
            return null;
        }

        return ['host' => $answeredBy, 'data' => $merged];
    }

    /**
     * Splits names into groups whose request URL, built for the longest host, stays within the limit.
     *
     * @param  list<string>  $names
     * @return list<list<string>>
     */
    protected function batches(string $path, array $names): array
    {
        if ($names === []) {
            return [[]];
        }

        $longestHost = array_reduce(
            $this->config->hosts,
            fn (int $longest, string $host): int => max($longest, strlen(rtrim($host, '/'))),
            0,
        );
        $budget = self::MAX_URL_BYTES - $longestHost - strlen($path) - 1;
        $batches = [];
        $current = [];

        foreach ($names as $name) {
            $candidate = [...$current, $name];

            if ($current !== [] && strlen($this->query($candidate)) > $budget) {
                $batches[] = $current;
                $candidate = [$name];
            }

            $current = $candidate;
        }

        $batches[] = $current;

        return $batches;
    }

    /**
     * Encodes names as the `icons` query string.
     *
     * @param  list<string>  $names
     */
    protected function query(array $names): string
    {
        return http_build_query(['icons' => implode(',', $names)]);
    }

    /**
     * Asks each host in turn and returns the first usable answer, or null when a host says the set is missing.
     *
     * @param  list<string>|null  $names  The `icons` query, or null for a path with no query.
     * @param  (Closure(TRemoteBody): bool)|null  $accepts  Whether a decoded body has the shape the caller needs.
     * @return array{0: string, 1: TRemoteBody}|null The answering host and its decoded body.
     *
     * @throws RemoteHostsUnavailableException When every host fails.
     */
    protected function fetch(string $path, ?array $names, ?Closure $accepts): ?array
    {
        $lastError = 'no hosts configured';

        foreach ($this->config->hosts as $host) {
            $base = rtrim($host, '/');
            $url = $base.$path.($names === null ? '' : '?'.$this->query($names));

            try {
                $response = $this->request()->get($url);
            } catch (ConnectionException $e) {
                $lastError = "{$e->getMessage()} ({$base})";

                continue;
            }

            $body = $this->decode($response);

            if ($body === 404) {
                return null;
            }

            if (! is_array($body) || ($accepts !== null && ! $accepts($body))) {
                $lastError = "HTTP {$response->status()} from {$base}";

                continue;
            }

            return [$base, $body];
        }

        throw RemoteHostsUnavailableException::forHosts($this->config->hosts, $lastError);
    }

    /**
     * Decodes a usable body, returning 404 for a missing set and null for anything unusable.
     *
     * @return TRemoteBody|int|null
     */
    protected function decode(Response $response): array|int|null
    {
        $status = $response->status();

        if ($status === 404) {
            return 404;
        }

        if ($status !== 200 || strlen($response->body()) > self::MAX_RESPONSE_BYTES) {
            return null;
        }

        $decoded = json_decode($response->body(), true);

        return $decoded === 404 || is_array($decoded) ? $decoded : null;
    }

    /**
     * Whether the body has array `icons` and, when present, array `aliases`.
     *
     * Contents stay unvalidated, as for a local set; every consumer narrows what it reads.
     *
     * @param  TRemoteBody  $body
     *
     * @phpstan-assert-if-true TRemoteSet $body
     */
    protected function hasIconSetShape(array $body): bool
    {
        return isset($body['icons']) && is_array($body['icons'])
            && (! array_key_exists('aliases', $body) || is_array($body['aliases']));
    }

    /**
     * Builds the shared request: user agent, JSON, no redirects and the per-host timeout, without retries.
     *
     * Moving to the next host is the retry, and a per-host retry would multiply the timeout.
     */
    protected function request(): PendingRequest
    {
        return Http::withUserAgent('laravel-iconify-api')
            ->acceptJson()
            ->withoutRedirecting()
            ->timeout($this->config->timeout)
            ->connectTimeout($this->config->timeout);
    }
}
