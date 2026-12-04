<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi;

use AbeTwoThree\LaravelIconifyApi\Icons\IconSvgRenderer;
use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetResolver as IconSetResolverContract;
use BackedEnum;
use Exception;
use Illuminate\Support\Str;

class LaravelIconifyApi
{
    /**
     * The cache store the package uses: `cache_store`, else the app's default store.
     */
    public function cacheStore(): string
    {
        $store = config()->get('iconify-api.cache_store') ?? config()->get('cache.default');

        if (! is_string($store)) {
            throw new Exception('Cache store must be a string');
        }

        return $store;
    }

    /**
     * The domain the API routes answer on, or null for any host.
     */
    public function domain(): ?string
    {
        $domain = config()->get('iconify-api.route_domain');

        if (! is_string($domain) && $domain !== null) {
            throw new Exception('Domain must be a string or null');
        }

        return $domain === '' ? null : $domain;
    }

    /**
     * The URL path the API routes live under.
     */
    public function path(): string
    {
        return Str::finish(config()->string('iconify-api.route_path'), '/').'api';
    }

    /**
     * Render an Iconify icon as inline SVG.
     *
     * @param  array<string, mixed>  $options
     */
    public function icon(string|BackedEnum $name, array $options = []): string
    {
        return app(IconSvgRenderer::class)->render($name, $options);
    }

    /**
     * Every icon set prefix the configured sources hold, each once, sorted as strings.
     *
     * Resolves the scoped resolver on each call: the facade keeps this object for the worker's life on Octane.
     *
     * @return list<string>
     */
    public function prefixes(): array
    {
        return app(IconSetResolverContract::class)->prefixes();
    }
}
