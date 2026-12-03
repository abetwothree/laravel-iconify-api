<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\IconSets\Remote;

use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconFinder;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetResolver;
use Closure;
use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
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
        $result = $this->fetch(
            '/collections',
            null,
            fn (array $body): bool => array_all($body, fn (mixed $value): bool => is_array($value)),
            false,
            null,
        );
        $prefixes = [];

        foreach (array_keys($result[1] ?? []) as $key) {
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
     * The returned host is the one that answered the first batch, for callers that record where icons came from.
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
        $current = null;

        foreach ($this->batches($path, $names) as $batch) {
            $result = $this->fetch($path, $batch, $this->hasIconSetShape(...), true, $current);

            if ($result === null) {
                return null;
            }

            [$host, $body] = $result;
            $current = $host;

            if (! $this->hasIconSetShape($body)) {
                return null;
            }

            $body['aliases'] ??= [];

            if ($merged === null) {
                $merged = $body;
                $answeredBy = $host;

                continue;
            }

            $merged['icons'] = array_replace($merged['icons'], $body['icons']);
            $merged['aliases'] = array_replace($merged['aliases'], $body['aliases']);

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
     * @param  bool  $missingIsAnswer  Whether a 404 means the thing does not exist, rather than a failed host.
     * @param  string|null  $startHost  A host to try first, as returned by an earlier call; the rest keep their order.
     * @return array{0: string, 1: TRemoteBody}|null The answering host and its decoded body.
     *
     * @throws RemoteHostsUnavailableException When every host fails.
     */
    protected function fetch(string $path, ?array $names, ?Closure $accepts, bool $missingIsAnswer, ?string $startHost): ?array
    {
        $lastError = 'no hosts configured';

        $bases = array_map(fn (string $host): string => rtrim($host, '/'), $this->config->hosts);

        if ($startHost !== null && in_array($startHost, $bases, true)) {
            $bases = [$startHost, ...array_filter($bases, fn (string $base): bool => $base !== $startHost)];
        }

        foreach ($bases as $base) {
            $url = $base.$path.($names === null ? '' : '?'.$this->query($names));

            try {
                $response = $this->request()->get($url);
            } catch (HttpClientException|TransferException $e) {
                $lastError = $this->describeFailure($e, $base);

                continue;
            }

            $body = $this->decode($response);

            if ($body === 404 && $missingIsAnswer) {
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
     * Describes a transport failure for the last-error message, never quoting a response body.
     *
     * Laravel's and Guzzle's request exceptions embed a body excerpt in their message, so only the status is used.
     */
    protected function describeFailure(HttpClientException|TransferException $e, string $base): string
    {
        if ($e instanceof ConnectionException) {
            return "{$e->getMessage()} ({$base})";
        }

        $status = match (true) {
            $e instanceof RequestException => $e->response->status(),
            $e instanceof BadResponseException => $e->getResponse()->getStatusCode(),
            default => null,
        };

        return $status === null ? class_basename($e)." from {$base}" : "HTTP {$status} from {$base}";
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
     * Whether the body has array `icons` and, when present, array `aliases` and `not_found`.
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
            && (! array_key_exists('aliases', $body) || is_array($body['aliases']))
            && (! array_key_exists('not_found', $body) || is_array($body['not_found']));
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
