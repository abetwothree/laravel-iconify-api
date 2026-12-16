<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\IconSets\Remote;

use AbeTwoThree\LaravelIconifyApi\Facades\LaravelIconifyApi;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSet;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetLayout;
use InvalidArgumentException;

readonly class RemoteFallbackConfig
{
    public const DEFAULT_HOSTS = ['https://api.iconify.design', 'https://api2.iconify.design'];

    public const DEFAULT_TIMEOUT = 2.0;

    /**
     * Holds the validated `remote_fallback` settings.
     *
     * @param  list<string>  $hosts  Iconify API base URLs, tried in order.
     * @param  float  $timeout  Seconds each host gets to answer.
     */
    public function __construct(
        public bool $enabled,
        public array $hosts,
        public float $timeout,
    ) {}

    /**
     * Reads `iconify-api.remote_fallback`, validating hosts and timeout only while it is enabled.
     *
     * A missing block or key means off, or the default, so an app that never published the new config still boots.
     *
     * @throws InvalidArgumentException When the fallback is enabled with an invalid hosts or timeout value.
     */
    public static function fromConfig(): self
    {
        $enabled = config()->boolean('iconify-api.remote_fallback.enabled', false);
        $block = config()->get('iconify-api.remote_fallback');
        $block = is_array($block) ? $block : [];

        if (! $enabled) {
            return new self(false, self::DEFAULT_HOSTS, self::DEFAULT_TIMEOUT);
        }

        $hosts = array_key_exists('hosts', $block) ? $block['hosts'] : self::DEFAULT_HOSTS;
        $timeout = array_key_exists('timeout', $block) ? $block['timeout'] : self::DEFAULT_TIMEOUT;

        if (! self::isValidHostList($hosts)) {
            throw new InvalidArgumentException(
                'The iconify-api.remote_fallback.hosts config must be a non-empty list of http or https URLs with no credentials, query or fragment.'
            );
        }

        if ((! is_int($timeout) && ! is_float($timeout)) || $timeout <= 0 || ! is_finite($timeout)) {
            throw new InvalidArgumentException(
                'The iconify-api.remote_fallback.timeout config must be a finite number of seconds above 0.'
            );
        }

        return new self(true, $hosts, (float) $timeout);
    }

    /**
     * Whether the fallback will make requests: enabled, and a cache store to hold what it fetches.
     */
    public function active(): bool
    {
        return $this->enabled && LaravelIconifyApi::cacheStore() !== '';
    }

    /**
     * Describes a remote set, keyed on the host list so a host change never reads icons cached under another.
     */
    public function iconSet(string $prefix): IconSet
    {
        return new IconSet($prefix, IconSetLayout::Remote, '', '', 'remote', implode("\n", $this->hosts));
    }

    /**
     * A cache token that changes with the host list, for keys that belong to no single set.
     */
    public function hostsToken(): string
    {
        return $this->iconSet('')->cacheToken();
    }

    /**
     * Whether the value is a non-empty list of http or https URLs that carry no credentials, query or fragment.
     *
     * Hosts are logged and joined with a path and query of their own, so those parts would leak or break the URL.
     *
     * @phpstan-assert-if-true list<string> $hosts
     */
    private static function isValidHostList(mixed $hosts): bool
    {
        if (! is_array($hosts) || $hosts === [] || ! array_is_list($hosts)) {
            return false;
        }

        foreach ($hosts as $host) {
            if (! is_string($host) || filter_var($host, FILTER_VALIDATE_URL) === false) {
                return false;
            }

            $parts = parse_url($host);

            if (! is_array($parts) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
                return false;
            }

            if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
                return false;
            }
        }

        return true;
    }
}
