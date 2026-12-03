<?php

declare(strict_types=1);

return [
    'enabled' => env('ICONIFY_API_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Iconify API Domain
    |--------------------------------------------------------------------------
    | You may change the domain where Iconify API should be active.
    | If the domain is empty, it will be active on your application's domain.
    |
    */

    'route_domain' => null,

    /*
    |--------------------------------------------------------------------------
    | Iconify API Route
    |--------------------------------------------------------------------------
    | Iconify API will be available under this URL path.
    |
    */

    'route_path' => 'iconify',

    /*
    |--------------------------------------------------------------------------
    | Iconify API middleware.
    |--------------------------------------------------------------------------
    | Optional middleware to use on every API request.
    |
    */

    'api_middleware' => [
        'web',
    ],

    /*
    |--------------------------------------------------------------------------
    | Icon Set Sources
    |--------------------------------------------------------------------------
    | Where icon sets are loaded from, tried in order: the first source that
    | holds a prefix wins. The built-in sources are `npm-icon-sets`
    | (`@iconify-json/*`), `npm-collection` (`@iconify/json`),
    | `composer-icon-sets` (packages of type `iconify-set`),
    | `composer-collection` (`iconify/json`) and `path` (a plain folder).
    | A custom source is a class implementing
    | `AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetSource`; it receives its
    | whole entry as the `$options` constructor argument.
    |
    | Upgrading from 1.x: a leftover `icons_location` still replaces the npm
    | paths until 3.0, and raises a deprecation notice at boot.
    |
    */

    'sources' => [
        ['source' => 'npm-icon-sets', 'path' => base_path('node_modules')],
        ['source' => 'npm-collection', 'path' => base_path('node_modules')],
        ['source' => 'composer-icon-sets'],
        ['source' => 'composer-collection'],
        // ['source' => 'path', 'path' => resource_path('icons')],
        // ['source' => App\Icons\MyIconSetSource::class],
    ],

    /*
    |--------------------------------------------------------------------------
    | Reject Unsafe Icon Bodies
    |--------------------------------------------------------------------------
    | When true, an icon whose body fails `IconBody::isSafe()` is reported as not
    | found and logged. Each setting has its own cache keys, so no `cache:clear`.
    |
    */

    'reject_unsafe_bodies' => env('ICONIFY_API_REJECT_UNSAFE_BODIES', false),

    /*
    |--------------------------------------------------------------------------
    | Iconify Icon Providers
    |--------------------------------------------------------------------------
    | By default, this package will use your Laravel application as the provider
    | for all iconify icons you install with NPM. If you would like to use a
    | different provider for a specific icon set, you can specify it here.
    |
    | @see https://iconify.design/docs/api/config.html#using-iconifyproviders
    | @see https://iconify.design/docs/api/providers.html#api-config
    */

    'custom_providers' => [
        // Example:
        // 'mdi' => [
        //     'resources' => [
        //         'https://api.iconify.design',
        //         'https://example.com',
        //     ],
        //     'rotate' => 1000,
        // ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Inline Icon Rendering
    |--------------------------------------------------------------------------
    | Render Iconify icons straight to SVG, without an HTTP request, through
    | the icon() helper, the namespaced AbeTwoThree\LaravelIconifyApi\icon()
    | function, LaravelIconifyApi::icon() or the <x-icon> Blade component.
    |
    | The helpers and the facade are always available. `iconify-api.enabled`
    | (`ICONIFY_API_ENABLED`) turns off the API routes, `@iconify` and
    | `<x-icon>`. `inline.enabled` and `inline.component` only control the
    | Blade component. `defaults` apply to every one of them and support any
    | SVG attribute (for example class, data-*, style) as well as any render
    | option (width, height, rotate, flip, inline, color).
    |
    */

    'inline' => [
        'enabled' => true,

        'defaults' => [
            'class' => '',
            // Any default SVG attribute or render option is supported.
            // 'data-source' => 'iconify-api',
            // 'style' => 'vertical-align: middle;',
            // 'width' => '1.5em',
            // 'inline' => true,
        ],

        'component' => [
            'enabled' => true,
            'name' => 'icon',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Cache driver
    |--------------------------------------------------------------------------
    | Cache driver to use for storing the icon set caches. Indices are used to speed up
    | icon response. Defaults to your application's default cache driver.
    |
    */

    'cache_store' => env('ICONIFY_API_CACHE_STORE', null),

    /*
    |--------------------------------------------------------------------------
    | Cache key prefix
    |--------------------------------------------------------------------------
    | Iconify API prefixes all the cache keys created with this value. If for
    | some reason you would like to change this prefix, you can do so here.
    |
    | The format of Iconify API cache keys is:
    | {cache-prefix}:{icon-set-prefix}:{token}:icon:{shape-version}:{icon-name} for
    | icons, and {cache-prefix}:{icon-set-prefix}:{token}:meta:{info|summary} for
    | icon set metadata. The token is derived from the set's source and installed
    | version, so an update never serves an old entry. While `reject_unsafe_bodies`
    | is on, {shape-version} is `2s`.
    |
    */

    'cache_key_prefix' => 'iconify-icons',

    /*
    |--------------------------------------------------------------------------
    | Cached lifetimes
    |--------------------------------------------------------------------------
    | `found_cache_ttl` is how many seconds a found icon, icon set info and icon
    | set summary stay cached. Cache keys follow the installed version of the set,
    | so `npm update` or a move between sources never serves a stale entry and no
    | `cache:clear` is needed. The TTL only lets entries of old versions age out.
    | Set it to null to keep entries forever, or 0 to stop caching them.
    |
    | `not_found_cache_ttl` is how many seconds a "this icon does not exist" result
    | stays cached. A miss can be minted for any name a caller invents, so it is
    | kept only briefly. Set this to 0 to stop caching misses entirely.
    |
    */

    'found_cache_ttl' => 2592000,

    'not_found_cache_ttl' => 300,

    /*
    |--------------------------------------------------------------------------
    | Maximum icons per API request
    |--------------------------------------------------------------------------
    | Upper bound on the number of names accepted in the `icons` query string of
    | the icon set routes. Requests above it are rejected with a 400. Set this to
    | 0 to remove the limit.
    |
    */

    'max_icons_per_request' => 200,
];
