<?php

declare(strict_types=1);

return [
    'enabled' => env('ICONIFY_API_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | API domain
    |--------------------------------------------------------------------------
    | The domain the API routes answer on. With null or an empty string, they
    | answer on any host.
    |
    */

    'route_domain' => null,

    /*
    |--------------------------------------------------------------------------
    | API path
    |--------------------------------------------------------------------------
    | The URL path the API routes start with, followed by `/api`. With the
    | default, the routes start with `/iconify/api`.
    |
    */

    'route_path' => 'iconify',

    /*
    |--------------------------------------------------------------------------
    | API middleware
    |--------------------------------------------------------------------------
    | Middleware that runs on every API route.
    |
    */

    'api_middleware' => [
        'web',
    ],

    /*
    |--------------------------------------------------------------------------
    | Icon set sources
    |--------------------------------------------------------------------------
    | The package tries these sources in order and reads a set from the first
    | one that holds its prefix. The built-in sources are `npm-icon-sets`
    | `composer-icon-sets` (packages of type `iconify-set`),
    | `composer-collection` (`iconify/json`),
    | (`@iconify-json/*`), `npm-collection` (`@iconify/json`),
    | and `path` (a plain folder).
    |
    | A custom source is a class that implements
    | `AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetSource`. The
    | container passes its whole entry to the constructor as `$options`.
    |
    | If a 1.x `icons_location` key is still set, it replaces the npm paths
    | until 3.0 and raises a deprecation notice at boot.
    |
    */

    'sources' => [
        ['source' => 'composer-icon-sets'],
        ['source' => 'composer-collection'],
        ['source' => 'npm-icon-sets', 'path' => base_path('node_modules')],
        ['source' => 'npm-collection', 'path' => base_path('node_modules')],
        // ['source' => 'path', 'path' => resource_path('icons')],
        // ['source' => App\Icons\MyIconSetSource::class],
    ],

    /*
    |--------------------------------------------------------------------------
    | Remote fallback
    |--------------------------------------------------------------------------
    | Off by default. When true, the package will fetch icons from a set that
    | no source has. It tries to fetch the icons from the first of `hosts` that
    | answers, then caches it and serves it like a local set.
    |
    */

    'remote_fallback' => [
        'enabled' => env('ICONIFY_API_REMOTE_FALLBACK', false),
        'hosts' => [
            'https://api.iconify.design',
            'https://api2.iconify.design',
        ],
        'timeout' => 2,
    ],

    /*
    |--------------------------------------------------------------------------
    | Reject unsafe icon bodies
    |--------------------------------------------------------------------------
    | When true, the package treats an icon whose body fails
    | `IconBody::isSafe()` as not found, and logs it when `log_channel` is set.
    | On and off use separate cache keys, so switching needs no `cache:clear`.
    |
    */

    'reject_unsafe_bodies' => env('ICONIFY_API_REJECT_UNSAFE_BODIES', false),

    /*
    |--------------------------------------------------------------------------
    | Log channel
    |--------------------------------------------------------------------------
    | Name a channel from config/logging.php to enable logging for this package.
    |
    */

    'log_channel' => env('ICONIFY_API_LOG_CHANNEL'),

    /*
    |--------------------------------------------------------------------------
    | Iconify providers
    |--------------------------------------------------------------------------
    | `@iconify` makes this app the default provider of Iconify's components.
    | Entries here add providers, keyed by provider name. An icon named
    | `@{provider}:{prefix}:{name}` loads from that provider's `resources`.
    | A provider keyed '' replaces this app as the default.
    |
    | @see https://iconify.design/docs/api/config.html#using-iconifyproviders
    | @see https://iconify.design/docs/api/providers.html#api-config
    */

    'custom_providers' => [
        // Example, for icons named `@public:{prefix}:{name}`:
        // 'public' => [
        //     'resources' => [
        //         'https://api.iconify.design',
        //         'https://example.com',
        //     ],
        //     'rotate' => 1000,
        // ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Inline icon rendering
    |--------------------------------------------------------------------------
    | Render Iconify icons straight to SVG, without an HTTP request, through
    | the icon() helper, the namespaced AbeTwoThree\LaravelIconifyApi\icon()
    | function, LaravelIconifyApi::icon() or the <x-icon> Blade component.
    |
    | The helpers and the facade are always available. Setting
    | `ICONIFY_API_ENABLED`, or `iconify-api.enabled`, to false turns off the
    | API routes, `@iconify` and `<x-icon>`. `inline.enabled` and
    | `inline.component` control the Blade component and nothing else.
    | `defaults` apply to all four ways of rendering. They take any SVG
    | attribute, such as class, data-* or style, and any render option:
    | width, height, rotate, flip, inline or color.
    |
    */

    'inline' => [
        'enabled' => true,

        'defaults' => [
            'class' => '',
            // Takes any SVG attribute or render option.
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
    | Cache store
    |--------------------------------------------------------------------------
    | The cache store that holds icons and icon set metadata. Null uses the
    | app's default store.
    |
    */

    'cache_store' => env('ICONIFY_API_CACHE_STORE', null),

    /*
    |--------------------------------------------------------------------------
    | Cache key prefix
    |--------------------------------------------------------------------------
    | Every cache key the package writes starts with this value.
    |
    */

    'cache_key_prefix' => 'iconify-icons',

    /*
    |--------------------------------------------------------------------------
    | Cache lifetimes
    |--------------------------------------------------------------------------
    | `found_cache_ttl` is how many seconds a found icon, icon set info and icon
    | set summary stay cached.
    |
    | `not_found_cache_ttl` is how many seconds a "this icon does not exist"
    | result stays cached.
    |
    */

    'found_cache_ttl' => 2592000,

    'not_found_cache_ttl' => 300,

    /*
    |--------------------------------------------------------------------------
    | Maximum icons per API request
    |--------------------------------------------------------------------------
    | The most names the icon set routes accept in one `icons` query string.
    | The API answers 400 to a request over it. Set it to 0 for no limit.
    |
    */

    'max_icons_per_request' => 200,
];
