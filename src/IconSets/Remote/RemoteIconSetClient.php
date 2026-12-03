<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\IconSets\Remote;

use AbeTwoThree\LaravelIconifyApi\Data\RemoteIconSetResponse;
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
use Psr\Http\Message\ResponseInterface;

/**
 * @phpstan-import-type TIconSetData from IconFinder
 * @phpstan-import-type TIcons from IconFinder
 * @phpstan-import-type TAliases from IconFinder
 * @phpstan-import-type TNotFound from IconFinder
 *
 * @phpstan-type TRemoteBody = array<array-key, mixed>
 * @phpstan-type TRemoteSet = array{icons: TIcons, aliases?: TAliases, not_found?: TNotFound}
 * @phpstan-type TRemoteSetWithAliases = array{icons: TIcons, aliases: TAliases, not_found?: TNotFound}
 */
class RemoteIconSetClient
{
    public const MAX_URL_BYTES = 500;

    public const MAX_RESPONSE_BYTES = 5242880;

    /**
     * Bytes asked of the body stream per read, since asking for the whole limit allocates it even for a tiny body.
     */
    protected const READ_CHUNK_BYTES = 65536;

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
        $result = $this->fetch('/collections', null, $this->safePrefixes(...), false, null);

        return $result[1] ?? [];
    }

    /**
     * Fetches the named icons of a set, batching names so every URL stays short, or null when the set does not exist.
     *
     * The returned host is the one that answered the first batch, for callers that record where icons came from.
     *
     * @param  list<string>  $names
     *
     * @throws RemoteHostsUnavailableException When every host fails.
     */
    public function icons(string $prefix, array $names): ?RemoteIconSetResponse
    {
        $path = '/'.rawurlencode($prefix).'.json';
        $merged = null;
        $answeredBy = '';
        $current = null;

        foreach ($this->batches($path, $names) as $batch) {
            $result = $this->fetch($path, $batch, fn (array $body): ?array => $this->withAliases($body, $prefix), true, $current);

            if ($result === null) {
                return null;
            }

            [$host, $body] = $result;
            $current = $host;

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

        return new RemoteIconSetResponse($answeredBy, $merged);
    }

    /**
     * Splits names into groups whose request URL, built for the longest host, stays within the limit.
     *
     * A name too long to fit a URL alone is never sent, so it reads as not found like any name a host omits.
     *
     * @param  list<string>  $names
     * @return list<list<string>>
     */
    protected function batches(string $path, array $names): array
    {
        $longestHost = array_reduce(
            $this->config->hosts,
            fn (int $longest, string $host): int => max($longest, strlen(rtrim($host, '/'))),
            0,
        );
        $budget = self::MAX_URL_BYTES - $longestHost - strlen($path) - 1;
        $sendable = array_values(array_filter($names, fn (string $name): bool => strlen($this->query([$name])) <= $budget));

        if ($sendable === []) {
            return [[]];
        }

        $batches = [];
        $current = [];

        foreach ($sendable as $name) {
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
     * @template T
     *
     * @param  list<string>|null  $names  The `icons` query, or null for a path with no query.
     * @param  Closure(TRemoteBody): (T|null)  $accepts  Turns a decoded body into what the caller needs, or null
     *                                                   when the body is unusable and the host counts as failed.
     * @param  bool  $missingIsAnswer  Whether a 404 means the thing does not exist, rather than a failed host.
     * @param  string|null  $startHost  A host to try first, as returned by an earlier call; the rest keep their order.
     * @return array{0: string, 1: T}|null The answering host and what `$accepts` made of its body.
     *
     * @throws RemoteHostsUnavailableException When every host fails.
     */
    protected function fetch(string $path, ?array $names, Closure $accepts, bool $missingIsAnswer, ?string $startHost): ?array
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

            $accepted = is_array($body) ? $accepts($body) : null;

            if ($accepted === null) {
                $lastError = $response->status() === 200
                    ? "unusable HTTP 200 response from {$base}"
                    : "HTTP {$response->status()} from {$base}";

                continue;
            }

            return [$base, $accepted];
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
        // Guzzle and Laravel wrap a guard's exception in their own, whose message names only the transfer event.
        for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof RemoteResponseTooLargeException) {
                return "{$cause->getMessage()} from {$base}";
            }
        }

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
     * The size check bounds memory, not just decoding: a compressed or faked body gets past the transfer guards,
     * so the body is read only to one byte past the limit and never held whole.
     *
     * @return TRemoteBody|int|null
     */
    protected function decode(Response $response): array|int|null
    {
        $status = $response->status();

        if ($status === 404) {
            return 404;
        }

        if ($status !== 200) {
            return null;
        }

        $raw = $this->boundedBody($response);

        if (strlen($raw) > self::MAX_RESPONSE_BYTES) {
            return null;
        }

        $decoded = json_decode($raw, true);

        return $decoded === 404 || is_array($decoded) ? $decoded : null;
    }

    /**
     * Reads the body from its start, stopping one byte past the limit.
     */
    protected function boundedBody(Response $response): string
    {
        $stream = $response->toPsrResponse()->getBody();

        // A response listener, such as a request logger, may already have read the stream to its end.
        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        $raw = '';

        do {
            $chunk = $stream->read(min(self::READ_CHUNK_BYTES, self::MAX_RESPONSE_BYTES + 1 - strlen($raw)));
            $raw .= $chunk;
        } while ($chunk !== '' && strlen($raw) <= self::MAX_RESPONSE_BYTES);

        return $raw;
    }

    /**
     * Lists the safe prefixes among the array-valued entries, or null when the body holds none.
     *
     * A stray scalar key such as `$schema` is skipped, but a body with no set at all is not a prefix list.
     *
     * @param  TRemoteBody  $body
     * @return list<string>|null
     */
    protected function safePrefixes(array $body): ?array
    {
        $sets = array_filter($body, is_array(...));

        if ($sets === []) {
            return null;
        }

        $prefixes = [];

        foreach (array_keys($sets) as $key) {
            if (IconSetResolver::isSafePrefix((string) $key)) {
                $prefixes[] = (string) $key;
            }
        }

        return $prefixes;
    }

    /**
     * Returns a valid body for the requested set with `aliases` filled in, or null when the body is not usable.
     *
     * A body naming another set would be cached, summary and all, under the requested prefix. Upstream may omit it.
     *
     * @param  TRemoteBody  $body
     * @return TRemoteSetWithAliases|null
     */
    protected function withAliases(array $body, string $prefix): ?array
    {
        if (array_key_exists('prefix', $body) && $body['prefix'] !== $prefix) {
            return null;
        }

        return $this->hasIconSetShape($body) ? [...$body, 'aliases' => $body['aliases'] ?? []] : null;
    }

    /**
     * Whether the body has the icons, aliases and not_found the finder reads, each of the shape it assumes.
     *
     * Every icon must be an array and every alias an array with a string parent, or the finder would crash on it.
     *
     * @param  TRemoteBody  $body
     *
     * @phpstan-assert-if-true TRemoteSet $body
     */
    protected function hasIconSetShape(array $body): bool
    {
        if (! isset($body['icons']) || ! is_array($body['icons']) || ! array_all($body['icons'], fn (mixed $icon): bool => is_array($icon))) {
            return false;
        }

        if (array_key_exists('aliases', $body) && (! is_array($body['aliases']) || ! array_all(
            $body['aliases'],
            fn (mixed $alias): bool => is_array($alias) && is_string($alias['parent'] ?? null),
        ))) {
            return false;
        }

        return ! array_key_exists('not_found', $body) || (is_array($body['not_found'])
            && array_is_list($body['not_found'])
            && array_all($body['not_found'], fn (mixed $name): bool => is_string($name)));
    }

    /**
     * Builds the shared request: user agent, JSON, no redirects, the per-host timeout and size guards, without retries.
     *
     * Moving to the next host is the retry, and a per-host retry would multiply the timeout. The guards stop a body
     * over the limit while it downloads, by its declared length and then by the bytes received.
     */
    protected function request(): PendingRequest
    {
        return Http::withUserAgent('laravel-iconify-api')
            ->acceptJson()
            ->withoutRedirecting()
            ->timeout($this->config->timeout)
            ->connectTimeout($this->config->timeout)
            ->withOptions([
                'on_headers' => fn (ResponseInterface $response) => $this->guardResponseSize((int) $response->getHeaderLine('Content-Length')),
                'progress' => fn (int $expected, int $received) => $this->guardResponseSize($received),
            ]);
    }

    /**
     * Throws once a response passes the byte limit, which makes Guzzle abort the transfer.
     *
     * @throws RemoteResponseTooLargeException
     */
    protected function guardResponseSize(int $bytes): void
    {
        if ($bytes > self::MAX_RESPONSE_BYTES) {
            throw RemoteResponseTooLargeException::overLimit(self::MAX_RESPONSE_BYTES);
        }
    }
}
