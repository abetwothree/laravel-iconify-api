# Laravel Iconify API & icon rendering

[![Latest Version on Packagist](https://img.shields.io/packagist/v/abetwothree/laravel-iconify-api.svg?style=flat-square)](https://packagist.org/packages/abetwothree/laravel-iconify-api)
[![Laravel Compatibility](https://badge.laravel.cloud/badge/abetwothree/laravel-iconify-api)](https://packagist.org/packages/abetwothree/laravel-iconify-api)
[![GitHub Tests Action Status](https://img.shields.io/github/actions/workflow/status/abetwothree/laravel-iconify-api/run-tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/abetwothree/laravel-iconify-api/actions?query=workflow%3Arun-tests+branch%3Amain)
[![GitHub Code Style Action Status](https://img.shields.io/github/actions/workflow/status/abetwothree/laravel-iconify-api/fix-php-code-style-issues.yml?branch=main&label=code%20style&style=flat-square)](https://github.com/abetwothree/laravel-iconify-api/actions?query=workflow%3A"Fix+PHP+code+style+issues"+branch%3Amain)
[![Total Downloads](https://img.shields.io/packagist/dt/abetwothree/laravel-iconify-api.svg?style=flat-square)](https://packagist.org/packages/abetwothree/laravel-iconify-api)

Make your Laravel application the API for the [Iconify](https://iconify.design/index.html) on-demand icon web components.

This package adds the API routes that Iconify's [on-demand icon components](https://iconify.design/docs/icon-components/) call, so they load icons from your application instead of Iconify's public API.

Its responses follow the [Node Iconify API](https://github.com/iconify/api), and it fills the role of Iconify's own [PHP implementation](https://github.com/iconify/api.php).

On-demand icons work with Livewire, Inertia and plain Blade views. One component renders any icon, and the browser fetches only the icons a page shows.

The package also renders Iconify icons to inline SVG in PHP code and Blade views similarly to [Blade UI Kit](https://github.com/blade-ui-kit/blade-ui-kit).

## Also by me

- [Laravel TypeScript Publish Package](https://github.com/abetwothree/laravel-ts-publish)
- [Tolki JS NPM packages](https://github.com/abetwothree/tolki)

## Requirements

- PHP 8.6, 8.5 or 8.4
- Laravel 13.x (13.45 or later) or 12.x

On PHP 8.6, use Laravel 13. Laravel 12 still calls `spl_object_hash()`, which PHP 8.6 deprecates.

## How to use

Install the package with Composer:

```bash
composer require abetwothree/laravel-iconify-api
```

Add this directive to the `<head>` of your main Blade layout, before your JS bundle:

```html
@iconify
```

The directive sets the [Iconify API provider](https://iconify.design/docs/api/providers.html#api-config) so on-demand icons load from your Laravel application instead of the public Iconify API.

If your application sends a Content Security Policy, see [Content Security Policy](#content-security-policy).

By default, the API routes start with this path:

```
/iconify/api
```

The routes are:

- `/iconify/api/{prefix}.json?icons={names}` returns the data for the named icons of one set. Separate several names with commas.
- `/iconify/api/{prefix}/icons.json?icons={names}` returns the same.
- `/iconify/api/collections` lists the icon sets your application can serve.
- `/iconify/api/collection?prefix={prefix}` returns one icon set's info.

### Error responses

The `icons` parameter must be one comma-separated string. The API answers `400` to a request that sends it as an array, such as `?icons[]=home&icons[]=account`.

The same rule applies to `prefix` on `/iconify/api/collection`. A missing prefix gets a `404`, and a prefix sent as an array gets a `400`.

On the icon set routes and `/iconify/api/collection`, an icon set that no source holds gets a `404`. So does a prefix that breaks the [prefix rules](#prefix-rules). The response names the set:

```json
{"error": "Could not find the icons file for the set: not-a-set"}
```

### How to display dynamic on-demand icons

To show on-demand icons, follow Iconify's [on-demand docs](https://iconify.design/docs/icon-components/) and use any of its component libraries.

You also need the icon set data. Install it with Composer or npm:

| | One set | Every set |
| --- | --- | --- |
| Composer | [`composer require iconify-set/{prefix}`](https://packagist.org/packages/iconify-set/) | [`composer require iconify/json`](https://packagist.org/packages/iconify/json) |
| npm | [`npm install @iconify-json/{prefix}`](https://www.npmjs.com/org/iconify-json) | [`npm install @iconify/json`](https://www.npmjs.com/package/@iconify/json) |

For example, `composer require iconify-set/heroicons` or `npm install @iconify-json/heroicons` installs the Heroicons set. Prefer single sets, because the full collection installs every Iconify collection set. The package works with any mix of the four. [Icon set sources](#icon-set-sources) explains where it looks and in what order. See Iconify's [icon data docs](https://iconify.design/docs/icons/icon-data.html#sources) for more about the packages.

### Content Security Policy

`@iconify` prints an inline `<script>` tag. A nonce-based Content Security Policy (`script-src 'nonce-…'`) blocks that tag unless it includes the nonce. The blocked script never sets `window.IconifyProviders`, so Iconify's components fall back to the public Iconify API. A strict `connect-src` blocks that request too, and no icons load.

If your app creates its nonce with `Vite::useCspNonce()`, directly or through a package such as [spatie/laravel-csp](https://github.com/spatie/laravel-csp#integration-with-vite), `@iconify` reads that nonce and adds it to the tag, the same way `@vite` does. You don't need to configure anything.

If your nonce comes from somewhere else, pass it to the directive. `@iconify` uses a nonce passed this way instead of the Vite one:

```blade
@iconify($nonce)
```

`@iconify` builds the tag on every render, so each request gets its own nonce.

After upgrading, run `php artisan view:clear` once. Blade recompiles a view only when its source file changes, so views compiled by an earlier version of this package still contain the old tag without a nonce.

If you added the nonce to the `@iconify` output yourself, for example by running `str_replace()` on what `IconifyDirective::render()` returns, remove that code. The tag now includes the nonce, so your code would add a second `nonce` attribute.

## Real-time inline icon rendering

The package can also render an icon to an SVG string in PHP, for pages that need the markup on the server. It finds and caches icons the same way the HTTP API does.

### Helper functions and facade

There are three ways to render an icon string. The global helper:

```php
$svg = icon('heroicons:clock');
```

The namespaced function, which cannot clash with another global `icon()`:

```php
use function AbeTwoThree\LaravelIconifyApi\icon;

$svg = icon('heroicons:clock');
```

The facade:

```php
use AbeTwoThree\LaravelIconifyApi\Facades\LaravelIconifyApi;

$svg = LaravelIconifyApi::icon('heroicons:clock');
```

All three accept a string-backed enum case in place of the name, such as the enums that `iconify-set/*` Composer packages ship:

```php
use IconifySet\Mdi;

$svg = icon(Mdi::AccountCheck);
```

Any string-backed enum whose values are `prefix:name` strings works. An int-backed enum throws an `InvalidArgumentException`.

In Blade:

```blade
@use('function AbeTwoThree\LaravelIconifyApi\icon')

{!! icon('heroicons:clock') !!}
```

Or using the facade, you can call `LaravelIconifyApi::icon()` directly in your Blade templates.

```blade
@use('AbeTwoThree\LaravelIconifyApi\Facades\LaravelIconifyApi')

{!! LaravelIconifyApi::icon('heroicons:clock') !!}
```

`@use('function …')` needs Laravel 12.11 or later. All three entry points return a raw SVG string, so Blade must print it with `{!! !!}`. Using `{{ }}` would escape the SVG markup.

You can pass SVG attributes as the second argument to the helper or facade method:

```php
$svg = icon('heroicons:clock', [
	'class' => 'w-6 h-6',
	'data-slot' => 'icon',
]);
```

### Using a different helper name

To get a different name, write a thin wrapper in your app:

```php
<?php

use AbeTwoThree\LaravelIconifyApi\Facades\LaravelIconifyApi;
use BackedEnum;

if (! function_exists('iconify_svg')) {
	/**
	 * @param  array<string, mixed>  $options
	 */
	function iconify_svg(string|BackedEnum $name, array $options = []): string
	{
		return LaravelIconifyApi::icon($name, $options);
	}
}
```

Then autoload the file from `composer.json`:

```json
"autoload": {
	"files": [
		"app/helpers.php" // The path to your helper file
	]
}
```

and run `composer dump-autoload`.

Don't name the wrapper `icon`. See [Naming and collision safety](#naming-and-collision-safety) for why.

### Blade component

In views, you can also use the Blade component:

```blade
@use('IconifySet\Mdi')

<x-icon name="heroicons:clock" />
<x-icon name="heroicons:clock" class="w-6 h-6" />
<x-icon name="heroicons:clock" data-slot="icon" />
<x-icon :name="Mdi::AccountCheck" />
```

`name` also takes a string-backed `prefix:name` enum case, imported with `@use` as above or passed in from the component's view data.

### Supported options

The helpers, the facade and the Blade component take the same options. Anything not listed below becomes an SVG attribute, so `onclick` and bindings like `@click`, `x-on:click` or `wire:model` render as written.

The package skips a key that is not a well-formed attribute name, which stops a key like `'x onload=alert(1)'` from opening a second live attribute. The check reads only the name, so it is not an XSS filter. The package also skips a value that is not a string, number, boolean or `__toString()` object. `null`, `false` and `''` produce no attribute rather than an empty one, and boolean `true` renders as `"1"`.

Every icon carries `class="iconify iconify--{provider} iconify--{prefix}"`, with your own `class` merged onto it. The package always computes `viewBox` from the icon data.

| Option | Values | Effect |
| --- | --- | --- |
| `width`, `height` | number, CSS length, `auto`, `unset` | Set one and the other follows the aspect ratio. Height defaults to `1em`, so a non-square icon gets a computed width. `auto` uses the icon's own viewBox size. `unset`, `undefined` and `none` omit the attribute, and omit the other one too unless you set it. |
| `color` | any CSS color | Rendered as `style="color: …"`, so it only affects monotone icons, the ones drawn with `currentColor`. The package drops a value containing `;`, `{`, `}`, `/*` or `*/`, with no warning and no fallback. `color-mix(…)` and other functions work. |
| `inline` | `true` | Adds `vertical-align: -0.125em` so the icon sits on the text baseline. |
| `rotate` | any integer, `"90deg"`, `"25%"` | Quarter turns, counted modulo 4. Units are case-sensitive and not trimmed. The package ignores a value that is not a whole number of quarter turns. |
| `flip` | `"horizontal"`, `"vertical"`, `"horizontal,vertical"` | Setting both is a 180° rotation, and it adds to `rotate`. |
| `hFlip`, `vFlip` | `true` | One axis each. Aliases: `h-flip`, `horizontal-flip`, `horizontalFlip`, and the `v-` equivalents. |
| `aria-hidden` | anything but `true` | Removes the default `aria-hidden="true"`. Also spelled `ariaHidden`. |

Boolean options accept only `true`, `"true"` and integer `1`. Blade passes every attribute as a string, so `<x-icon inline />` and `h-flip="true"` work while `inline="1"` does nothing and raises no error.

A missing or malformed icon name renders an empty string, with no exception and no log entry. An icon set that no source holds is different. `icon()`, `<x-icon>` and the facade throw an `AbeTwoThree\LaravelIconifyApi\IconSets\IconSetNotFoundException`, so a typo in a prefix raises an error.

```blade
<x-icon name="heroicons:clock" width="32" color="rebeccapurple" inline />
<x-icon name="heroicons:clock" rotate="90deg" h-flip="true" />
```

```php
$svg = icon('heroicons:clock', ['width' => 32, 'color' => 'rebeccapurple', 'inline' => true]);
```

The package always writes your own `style` last, so it overrides the `color` and `inline` styles the package generates.

Iconify's React, Vue and Svelte components take some props that only make sense in those frameworks: `icon`, `mode`, `ssr`, `onLoad`, `children`, `fallback`, `customise` and `_ref`. The package accepts and ignores them instead of writing them as attributes. It does not implement the other render modes, `mode="bg"` and `mode="mask"`, so icons always render as inline `<svg>`.

### Missing icons and icon sets

What happens depends on which part of the name is wrong:

| Name | `icon()` and the facade | `<x-icon>` | `/iconify/api/{prefix}.json?icons=…` |
| --- | --- | --- | --- |
| An icon the installed set does not have, such as `heroicons:not-real` | Empty string | Renders nothing | `200`, with the name listed under `not_found` |
| Not an icon name: blank, an empty prefix or name (`:clock`, `heroicons:`), too many colons, or one word with no colon or dash (`box`) | Empty string | Renders nothing | n/a |
| A prefix that no source holds, such as `fa6-solid:house` | Throws `IconSetNotFoundException: Could not find the icons file for the set: fa6-solid` | Throws, so the page returns a `500` | `404` |

The first two rows produce no exception and no log entry. The last row also covers a mistyped prefix (`heroicon:clock`), and a name without a colon, which is read as `prefix-name`: `heroicons-clock` renders the Heroicons clock, while `user-circle` looks for a set called `user` and throws. `/iconify/api/collection?prefix=…` returns a `404` for an uninstalled set too.

To fix the last row, install the set, for example with `composer require iconify-set/{prefix}` or `npm install @iconify-json/{prefix}`. If your `sources` read from other folders, put the set where they look (see [Icon set sources](#icon-set-sources)). The failed lookup is not cached, so the icon renders on the next request.

With the [remote fallback](#remote-fallback) on, a prefix that no source holds may load from an Iconify API instead of failing. An icon missing from an installed set (first row) never goes remote.

### Naming and collision safety

Composer loads every dependency's `files` before your app's own, so the package's global `icon()` exists first.

- If your app guards its `icon()` with `if (! function_exists('icon'))`, PHP never declares it, and nothing warns you.
- An unguarded one fails with `Cannot redeclare function icon()`.

To keep your own `icon()`, pick one of these:

- Name your function something else. See [Using a different helper name](#using-a-different-helper-name).
- Call the namespaced function or the facade, which never collide.
- Require your own `icon()` before `vendor/autoload.php` in `public/index.php`, `artisan` and your PHPUnit bootstrap. The package then finds yours and skips its own declaration. This does not cover Laravel Octane, whose worker loads `vendor/autoload.php` itself. Under Octane, use another name or the namespaced function.

If another package also declares a global `icon()`, whichever Composer loads first wins, but only when that package guards its declaration with `function_exists`. An unguarded one fails with `Cannot redeclare function icon()`. The namespaced function and the facade are unambiguous.

If your app already has a Blade component with the same name, the package does not register its own.

You can rename or disable the Blade component, and set rendering defaults, in `config/iconify-api.php`:

```php
'inline' => [
	'enabled' => true,

	'defaults' => [
		'class' => '',
		// Any default SVG attribute or render option is supported.
		// Examples:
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
```

`inline.enabled` and `inline.component` only affect the Blade component. `defaults` apply to every entry point.

The package applies `defaults` to every rendered icon. Options passed for one icon, as helper options or Blade attributes, override matching keys, except `class`, which the package merges. `defaults` takes render options such as `width`, `height`, `rotate`, `flip`, `inline` and `color` as well as plain SVG attributes.

## Untrusted icon sets

The package serves and renders icon bodies exactly as they appear in the set file, through the API, `icon()`, `<x-icon>` and the facade. Iconify does not check bodies either. It assumes the set's author already did, so a body from a set you do not fully trust can contain script.

`<x-icon>` prints the rendered SVG exactly as it is and never compiles it as a Blade template, so text in a body or an attribute value that looks like Blade syntax appears as written.

Check a body with `IconBody::isSafe()`, which returns a `bool`:

```php
use AbeTwoThree\LaravelIconifyApi\Icons\IconBody;

if (! IconBody::isSafe($body)) {
    // Skip or report the icon.
}
```

It rejects a body that contains any of these:

- A `<script>` element.
- Any `on*` event attribute, such as `onload` or `onbegin`.
- Any `href` or `xlink:href` that does not start with `#` or `data:image/`. The check reads the value after decoding HTML entities, so it catches `&#106;avascript:`.
- A `<foreignObject>`, `<iframe>`, `<embed>`, `<object>`, `<noscript>`, `<template>` or `<meta>` element.
- SMIL animation whose `attributeName` targets `href`.

It accepts `#id` references from gradients, masks and `<use>`, `data:image/` hrefs, and SMIL animation of other attributes. Every icon in `@iconify/json` passes.

The check never modifies a body. It rejects known ways of running script, but it is not an HTML sanitizer.

### Skipping unsafe icons automatically

To have the package run `IconBody::isSafe()` for you, set `reject_unsafe_bodies` to `true` in `config/iconify-api.php`, or set `ICONIFY_API_REJECT_UNSAFE_BODIES=true` in your `.env`. It is off by default, so output matches upstream Iconify.

With it on, the package treats an icon that fails the check, or an alias of one, as not found. The API lists the icon under `not_found`, and `icon()`, `<x-icon>` and the facade render nothing. The package also skips an icon whose `body` is missing or is not a string.

Each time the package reads a skipped icon from its set file, it logs a warning with the set prefix and the icon name. That happens once per `not_found_cache_ttl` window, or on every request when the TTL is 0.

The env value must be `true` or `false`. A value of `1` throws an `InvalidArgumentException`, as it does for `ICONIFY_API_ENABLED`.

It checks every set, because the package cannot tell a custom set from an official one.

Turning it on or off takes effect at once, with no `cache:clear`. Each setting has its own cache keys, so the package never serves an icon it cached under the other setting.

## Icon set sources

The package looks for an icon set in an ordered list of sources and uses the first one that holds its prefix. The default order is:

1. `composer-icon-sets`: Composer packages of type `iconify-set`, such as `iconify-set/{prefix}`.
2. `composer-collection`: the full Composer collection, `iconify/json`.
3. `npm-icon-sets`: single npm sets, `node_modules/@iconify-json/{prefix}`.
4. `npm-collection`: the full npm collection, `node_modules/@iconify/json`.

So the package reads a set installed through both npm and Composer from npm. `/iconify/api/collections` and `LaravelIconifyApi::prefixes()` list each prefix once, whichever sources hold it.

To change the order, drop a source or add one, publish the config and edit `sources`:

```php
'sources' => [
    ['source' => 'composer-icon-sets'],
    ['source' => 'npm-icon-sets', 'path' => base_path('node_modules')],
    ['source' => 'path', 'path' => resource_path('icons')],
],
```

The npm sources need the `path` of the `node_modules` folder that holds the packages. A source may appear more than once, for example two `path` sources with different folders, and the earlier one wins.

### Your own icon sets

The `path` source reads a plain folder of icon sets in Iconify's [JSON format](https://iconify.design/docs/types/iconify-json.html). Each set is either a folder, `{prefix}/icons.json` with an optional `{prefix}/info.json`, or one `{prefix}.json` file that keeps its info under an `info` key. When a folder holds both forms of a prefix, the folder wins.

### Custom sources

To load sets from anywhere else, write a class that implements `AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetSource` and put its class name in `source`. The container builds the class and passes the whole config entry to its constructor as `$options`, so the entry can carry your own keys:

```php
'sources' => [
    ['source' => App\Icons\BrandIconSource::class, 'file' => resource_path('brand.json')],
    ['source' => 'npm-icon-sets', 'path' => base_path('node_modules')],
],
```

```php
namespace App\Icons;

use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetSource;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSet;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetLayout;

class BrandIconSource implements IconSetSource
{
    public function __construct(protected array $options) {}

    public function find(string $prefix): ?IconSet
    {
        $file = $this->options['file'];

        if ($prefix !== 'brand' || ! is_file($file)) {
            return null;
        }

        // The prefix, the layout, the icons file, the info file, a source name and a version.
        return new IconSet('brand', IconSetLayout::Combined, $file, $file, 'brand', filemtime($file).'@'.$file);
    }

    public function prefixes(): array
    {
        return is_file($this->options['file']) ? ['brand'] : [];
    }
}
```

`find()` returns null for a prefix the source does not hold, and `prefixes()` lists every prefix it does. A `Split` set names its `icons.json` and `info.json` separately; a `Combined` set names one file twice.

The version feeds the set's cache token, so give it everything that tells one copy of the set from another. The example uses the file's modified time and its location, so two `BrandIconSource` entries pointing at different files never share cached icons.

### Prefix rules

A prefix may hold any character except those that could point outside a source's folder or break a cache key. The package rejects a prefix that:

- is empty, or a lone `.`
- holds `/`, `\` or `:`
- holds `..`
- holds a control character

The package treats a rejected prefix as a set that does not exist, and checks it before any source sees it, so a custom source never receives one. It does not apply Iconify's own name pattern, so a hand-made set may use a prefix such as `myIcons` or `my_icons`.

### Remote fallback

Apps that render icon names from data, such as a CMS field, cannot always install every set in advance. With the remote fallback on, a set that no source holds is fetched from an Iconify API on the server, cached, and served like an installed set. That covers `icon()`, the facade, `<x-icon>`, `/iconify/api/{prefix}.json` and `/iconify/api/{prefix}/icons.json`. The browser still talks only to your app.

It is off by default. With it off, the package sends no outbound request. Turn it on with `ICONIFY_API_REMOTE_FALLBACK=true`, or in the published config:

```php
'remote_fallback' => [
    'enabled' => env('ICONIFY_API_REMOTE_FALLBACK', false),
    'hosts' => ['https://api.iconify.design', 'https://api2.iconify.design'],
    'timeout' => 2,
],
```

- `enabled` is read as a strict boolean, so the env value must be `true` or `false`. `1` throws an `InvalidArgumentException`.
- `hosts` must be a non-empty list of `http` or `https` base URLs. A base URL may include a path, such as `https://example.com/iconify`, but no credentials, query or fragment. List a self-hosted Iconify API here to use it instead. Every entry must serve the same icon data, for example mirrors of one Iconify API, because a request can fail over to any of them.
- `timeout` is the seconds each host gets to answer. It must be a finite number above 0.
- `php artisan about` shows the state in its `Remote fallback` row: `off`, `off (no cache store)`, `on:` followed by the hosts, or the config error.

Installing the set is still the better fix: `composer require iconify-set/{prefix}`. The fallback is for sets you cannot know in advance.

#### Which sets go remote

Only a prefix that no locally installed source holds can go remote. A made-up prefix sends no icon request and fails as it does without the fallback. The only request it can cause is the `/collections` request that refreshes the prefix list: once a day, or every `not_found_cache_ttl` seconds (60 when that is `0`) while that request keeps failing. An icon missing from an installed set never goes remote. `/iconify/api/collections`, `/iconify/api/collection` and `LaravelIconifyApi::prefixes()` stay local and never list remote sets.

#### What leaves your server

The set prefix and the icon names, as `GET {host}/{prefix}.json?icons=...` and `GET {host}/collections`, with the `User-Agent` `laravel-iconify-api`. The package does not follow redirects. It tries the hosts in order, each with `timeout`, and does not retry: the next host is the retry. Hosts come only from config, so request input cannot choose a destination.

#### Remote caching

The package caches remote icons and the set summary under a token built from the `hosts` list, so changing `hosts` starts fresh. Found icons live for `found_cache_ttl` and misses for `not_found_cache_ttl`. The package refreshes the list of remote prefixes every 24 hours.

A remote token has no set version. A redrawn icon on Iconify appears after `found_cache_ttl`, or after `php artisan cache:clear`. When you install the set later, it moves to a local source, and the package never reads its remote entries again.

The fallback needs a cache. With `cache_store` set to `''` it stays off, and `php artisan about` says `off (no cache store)`. An `array` store, or `found_cache_ttl` of `0`, works but fetches far more often.

#### Outages

- A host counts as failed on a connection error, a timeout, any other HTTP client error, a status other than 200, a redirect, or a 200 body that is oversized, not JSON or malformed. The package then tries the next host.
- A 404 for a set's icons is not a failure. It means the host does not have that set, so the package tries no other host and the set fails as it does without the fallback.
- Cached remote icons keep serving.
- When every host fails, the package stops sending requests for `not_found_cache_ttl` seconds, or 60 when that is `0`.
- A failed refresh of the prefix list keeps the last good list.
- In an API batch that mixes cached and new names during an outage, the response serves the cached ones and lists the new ones under `not_found`, uncached.
- An outage is never cached as "this icon does not exist".

#### Logs

Each remote fetch logs a warning:

```text
Icon set "{prefix}" was loaded from {host} because no configured source holds it. Install it, for example with composer require iconify-set/{prefix}.
```

When every host fails, it logs `The remote icon fallback could not reach any host.` Install the sets the first warning names.

#### Protect the API when you turn it on

An invented icon name on a real remote prefix costs one or more outbound requests per uncached API call, because a batch splits when its URL would pass 500 bytes. Add Laravel's `throttle` middleware to `api_middleware` in the config, for example `'throttle:60,1'`. Remote bodies are third-party content, so also turn on [`reject_unsafe_bodies`](#skipping-unsafe-icons-automatically).

## Advanced configuration

To configure the package, publish its config file:

```bash
php artisan vendor:publish --tag="iconify-api-config"
```

This writes `config/iconify-api.php`. The [config file](config/iconify-api.php) documents every setting.

After you change it, clear the caches:

```bash
php artisan config:clear
php artisan cache:clear
php artisan view:clear
```

## Icon caching

This package caches icon data through Laravel's cache as icons are requested, so the cache holds only the icons your application uses. Set `cache_store` in `config/iconify-api.php` to pick a store, or leave it unset to use your default.

Cache keys follow the installed icon set. Each key carries a short token derived from the set's source and version (for a set loaded by the [remote fallback](#remote-fallback), from the `hosts` list), so `npm update`, a Composer update, or a move from npm to Composer reads fresh entries and a redrawn icon never serves its old body. You do not need `php artisan cache:clear` after updating an icon set. For a set read from a `path` source, which has no package version, the token follows the modification times of the set's `icons.json` and `info.json` (or of the single `{prefix}.json` file) and where that file is. Two folders that serve one prefix never share entries. The times count to the second, so two redraws within one second keep the same token. If you edit a set again within the second it was cached, run `php artisan cache:clear`.

Found icons, icon set info and icon set summaries expire after 30 days (`2592000` seconds), which lets entries of old versions age out. Change that with `found_cache_ttl`, set it to `null` to keep them forever, or set it to `0` to skip caching them.

A plain `cache:clear` empties only your default store. If `cache_store` names a different store, pass it, for example `php artisan cache:clear redis`.

Misses expire after 300 seconds, since any name a caller invents produces one. Change that with `not_found_cache_ttl`, or set it to `0` to skip caching misses. The API routes also cap how many icons one request may ask for with `max_icons_per_request` (200 by default, `0` for no limit); anything over the cap gets a `400`.

Cache keys look like `{cache_key_prefix}:{icon-set-prefix}:{token}:icon:{shape-version}:{icon-name}`, with `meta:info` or `meta:summary` in place of `icon:{shape-version}:{icon-name}` for icon set metadata. While `reject_unsafe_bodies` is on, `{shape-version}` is `2s` instead of `2`. The package replaces a name that a cache key cannot hold, one with a space or longer than 128 bytes, with its SHA-256 hash. No published icon set has such a name. Any key, icon or metadata, that would run past 250 bytes once the cache store adds its own prefix becomes `{cache_key_prefix}:h:{hash}`, which keeps it within memcached's limit and the `database` store's key column.

## Deploying to Production

The package reads icon set files at runtime, not only while you build. A deploy that builds your assets and then drops `node_modules` leaves the server without your npm icon sets. Every page that renders `<x-icon>` or `icon()` then fails with `Could not find the icons file for the set: {prefix}`, and the API returns a `404` for that set.

Pick one of the setups below.

### Install icon sets with Composer

Sets installed with `composer require iconify-set/{prefix}` live in your `require` and sit in `vendor/`, so `composer install --no-dev` puts them on the server with the rest of your PHP dependencies. Nothing else is needed. Keep them out of `require-dev`.

To move from npm sets, require the same prefixes with Composer and uninstall the `@iconify-json/*` packages. The default `sources` already include `composer-icon-sets`, and the cache token follows the source, so no config change or `cache:clear` is needed.

### Keep icon sets as runtime dependencies

Install icon sets without `-D`, so they land in `dependencies`. Laravel keeps its build tools (`vite`, `laravel-vite-plugin`, `tailwindcss`) in `devDependencies`. Build, prune the dev dependencies, and deploy what is left:

```bash
npm ci
npm run build
npm prune --omit=dev
```

In a Docker multi-stage build, prune at the end of the assets stage and copy `node_modules` into the final image. Add `node_modules` to a `.dockerignore` next to the Dockerfile too. Otherwise `COPY . .` copies your machine's `node_modules` over the ones `npm ci` installed in the image, and platform-specific build tools can fail there.

```dockerfile
FROM node:26-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY . .
RUN npm run build && npm prune --omit=dev

FROM php:8.5-fpm-alpine
WORKDIR /var/www/html
# ...
COPY --from=assets /app/public/build ./public/build
COPY --from=assets /app/node_modules ./node_modules
```

To ship only the icon data, copy `/app/node_modules/@iconify-json` to `./node_modules/@iconify-json` instead.

### Ship the icon JSON with your app

Copy the folder of each set you use into a directory you commit:

```text
resources/icons/heroicons/
resources/icons/mdi/
```

Then add a `path` source for it in `config/iconify-api.php` (see [Your own icon sets](#your-own-icon-sets)):

```php
'sources' => [
    ['source' => 'path', 'path' => resource_path('icons')],
    ['source' => 'npm-icon-sets', 'path' => base_path('node_modules')],
    ['source' => 'npm-collection', 'path' => base_path('node_modules')],
    ['source' => 'composer-icon-sets'],
    ['source' => 'composer-collection'],
],
```

Production then needs neither npm nor the set packages. In exchange, you refresh the copy by hand when a set updates. The `path` source's cache token follows the files' modification times, so the refreshed copy needs no `cache:clear` (see [Icon caching](#icon-caching)).

The icon cache replaces none of these setups. An icon is cached only after its first request, so an icon nobody has requested yet, or any icon after a deploy that clears the cache, still reads its set file.

The package caches no file paths, and the cache keys of npm and Composer sets follow the installed version, not the folder. A zero-downtime deploy into a new release folder needs no icon step.

## Laravel Boost

The package ships a [Laravel Boost](https://laravel.com/docs/boost) guideline and an agent skill, `rendering-iconify-icons`, so AI agents working in your app render icons through this package. Run `php artisan boost:install`, or `php artisan boost:update` if Boost is already set up, and select `abetwothree/laravel-iconify-api` when it asks which third-party guidelines and skills to add.

## Missing Features

The package started as an API for on-demand icons. These endpoints of the Node Iconify API are not built yet and are planned for later releases:

- [ ] Icon data in JSONP callback format.
- [ ] Listing the icons in a collection.
- [ ] Listing the icons in a collection by category.
- [ ] Icon search.
- [ ] Icon keywords.

## Upgrading to 2.0

Entries are ordered by how many apps they affect.

### Laravel 11 is no longer supported

Version 2.0 requires Laravel 13.45 or later, or Laravel 12.x, and PHP 8.4 or later. Upgrade Laravel before you upgrade this package. PHP 8.6 needs Laravel 13.45 or later.

### `icons_location` is replaced by `sources`

Detection: your published `config/iconify-api.php` still has an `icons_location` key.

Version 2.0 reads icon sets from the ordered `sources` list described in [Icon set sources](#icon-set-sources). Until 3.0, a leftover `icons_location` keeps working. While it is a non-empty string, it replaces the `path` of the `npm-icon-sets` and `npm-collection` sources. Boot then raises this `E_USER_DEPRECATED`:

```
The iconify-api.icons_location config was replaced by iconify-api.sources in 2.0. Its value is still used as the path of the npm sources until 3.0. Move it into iconify-api.sources and remove icons_location from config/iconify-api.php. See https://github.com/abetwothree/laravel-iconify-api#upgrading-to-20
```

Laravel sends it to the `deprecations` log channel, which is off by default, so you see nothing unless `LOG_DEPRECATIONS_CHANNEL` (or a `deprecations` channel) is set.

If you kept the default, `base_path('node_modules')`, delete `icons_location`. Otherwise move its value into the npm sources, then delete it:

```php
'sources' => [
    ['source' => 'npm-icon-sets', 'path' => '/path/that/was/in/icons_location'],
    ['source' => 'npm-collection', 'path' => '/path/that/was/in/icons_location'],
    ['source' => 'composer-icon-sets'],
    ['source' => 'composer-collection'],
],
```

A published config with no `sources` key gets the default list.

### Cache keys changed

Every cache key now carries the icon set's token, so v1 entries are never read again and linger until the cache evicts them. Run `php artisan cache:clear` once after upgrading, because v1 found-icon, info and summary entries had no TTL (v1 misses expired after 300 seconds). After that, updating an icon set needs no cache clearing.

### Cached icons now expire after 30 days

Found icons, icon set info and icon set summaries used to be cached forever. They now expire after `found_cache_ttl` seconds, `2592000` (30 days) by default. Set `found_cache_ttl` to `null` for the old behaviour.

### Prefixes holding path or key separators are rejected

The package now treats a prefix that is empty, is a lone `.`, or holds `/`, `\`, `:`, `..` or a control character as a set that does not exist. The API answers `404`, and `icon()` throws `IconSetNotFoundException`. Such a prefix could point outside an icon set folder. No published Iconify set uses one. See [Prefix rules](#prefix-rules).

### An unknown icon set answers 404

The API routes answered `500` for an icon set that is not installed, so every request for a made-up set reached your error tracker. They now answer `404` with `{"error": "Could not find the icons file for the set: {prefix}"}`, the shape of their other errors.

`icon()`, `<x-icon>` and the facade still throw, unless you turn on the opt-in [remote fallback](#remote-fallback). The exception is now an `AbeTwoThree\LaravelIconifyApi\IconSets\IconSetNotFoundException`, with the same message. It extends `RuntimeException`, so code that catches `Exception` still catches it.

### Removed and changed extension points

These are gone:

- `LaravelIconifyApi::iconsLocation()`, `fullSetLocation()`, `fullSetsJsonLocation()`, `singleSetLocation()` and `singleSetJsonLocation()`.
- The static properties `LaravelIconifyApi::$fullSetFolder` and `LaravelIconifyApi::$singleSetFolder`.
- The `AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconSetsFileFinder` contract and its `Icons\IconSetsFileFinder` and `Icons\IconSetsFileFinderCached` classes.
- `CacheRepository::getFileSet()` and `setFileSet()`. The package no longer caches file paths, so a deploy into a new release folder is read at once. Old `meta:file:*` cache entries are never read again, and `php artisan cache:clear` drops them.

These changed:

- The `CacheRepository` methods `getIcons()`, `setIcon()`, `getIconSetInfo()`, `setIconSetInfo()`, `getIconSetInfoSummary()` and `setIconSetInfoSummary()` take an `AbeTwoThree\LaravelIconifyApi\IconSets\IconSet` where they took a prefix string.
- `IconFinder`, `IconSetInfoFinder` and `IconSetInfoSummaryFinder` take an `AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetResolver` instead of the file finder, and the cached finders take the resolver as their last constructor argument. To find where a set lives, resolve that contract and call `resolve($prefix)`. The `IconSet` it returns holds `iconsFile` and `infoFile`.
- `IconFinder::find()`, `IconFinder::findInData()` and `RemoteIconSets::find()` return an `AbeTwoThree\LaravelIconifyApi\Data\FoundIcons` of `IconEntry` objects. `CacheRepository::getIcons()` returns `CachedIcons`, whose `missing` lists the names that weren't cached. `setIcon()` takes an `IconEntry`. `IconDataResolver::resolve()` takes an `IconEntry`. A custom `IconFinder` must return `FoundIcons`. The `TIconData` and `TFoundIcons` PHPStan types are gone from `Icons\Contracts\IconFinder`. Use `IconEntry` (shape `TIconEntryArray`) and `FoundIcons` instead.
- `LaravelIconifyApi::prefixes()` stays, and now lists the prefixes of every source.
- `IconSetInfoFinder::find()`, `CollectionInfo::get()` and each value of `CollectionsInfo::get()` return an `AbeTwoThree\LaravelIconifyApi\Data\IconSetInfo`. Its `prefix` is always a string: when the info names none, or one that is not a string, it is the requested prefix. Its `info` array holds every key the set's info has, unvalidated. `CollectionsInfo::get()` returns an array keyed by `array-key`, because a digits-only prefix becomes an int key, so read the prefix from `$info->prefix`, not from the key. A custom `IconSetInfoFinder` must return `IconSetInfo`. The `CacheRepository` info getter and setter use `IconSetInfo`. The `TIconSetInfo` and `TIconInfoCollection` PHPStan types are gone.
- `IconSetInfoSummaryFinder::find()`, `summarize()` and `RemoteIconSets::summary()` return an `AbeTwoThree\LaravelIconifyApi\Data\IconSetSummary`, and `IconDataResponse::get()` returns an `IconResponse`. A custom `IconSetInfoSummaryFinder` must return `IconSetSummary`. Their `TIconSetInfoSummary` and `TIconResponse` PHPStan types are gone. `lastModified` is null when the set has no truthy one, where the array left the key out. The `CacheRepository` summary getter and setter use `IconSetSummary`. `summarize()` drops a root value its field cannot hold, such as a boolean `width`, where it used to copy it, so `/iconify/api/{prefix}.json` now leaves that key out for a malformed set.
- `CacheRepository::getRemotePrefixList()` returns an `AbeTwoThree\LaravelIconifyApi\Data\RemotePrefixList`, and `setRemotePrefixList()` now takes `(string $hostsToken, RemotePrefixList $list)` where it took `(string $hostsToken, array $prefixes, int $refreshAfter)`. The list holds `prefixes` and `refreshAfter`. The `TRemotePrefixList` PHPStan type is gone from `CachesRemoteState`. `RemoteIconSetClient::icons()` returns an `AbeTwoThree\LaravelIconifyApi\Data\RemoteIconSetResponse` with `host` and `data` properties, where it returned an array with those keys.
- `IconifySvgBuilder::build()` returns an `AbeTwoThree\LaravelIconifyApi\Data\IconBuildResult` with `attributes`, `viewBox` and `body` properties, where it returned an array with those keys. `json_encode()` and `toArray()` give the old array. In `IconSvgRenderer`, `parseIconName()` returns an `IconName` (`provider`, `prefix`, `name`), and `buildAutomaticClasses()` and `buildSvg()` take one as an argument. In `ComposerIconSetsSource`, `installed()` returns `InstalledIconSetPackage` objects (`package`, `path`, `prefix`), and `$installed` holds them. These protected members used arrays.
- Subclasses meet these protected changes. In `IconFinder`, `appendAliasChain()` takes `array &$icons, array &$aliases` where it took `array &$iconResponse`, and `hasUnsafeBody()` takes an `IconEntry`. In `IconDataResolver`, `resolveChain()` takes an `IconEntry`. In `IconDataResponse`, `flattenIconResponse()` takes `(IconSetSummary $summary, FoundIcons $found)` and returns an `IconResponse`, and `iconsUnderRoot()` takes `(IconEntry $entry, IconSetSummary $summary)`. In `RemoteIconSets`, `fetch()` returns a `?FetchedIconSet` (`data` and `summary`) where it returned an array, `unfetched()` returns `FoundIcons`, `rememberFallbackSummary()` takes `FoundIcons`, and `$summaries` and `$fallbackSummaries` hold `IconSetSummary` objects. The protected constant `IconSetInfoSummaryFinder::PROPS_TO_COPY` is gone, and so is the `TRemoteFetch` PHPStan type.

### `enabled = false` no longer breaks `icon()`

The package bound its services at boot, and `iconify-api.enabled => false` skips boot, so `icon()` and the facade threw a `BindingResolutionException`. The services are now bound at register time and stay bound when the package is disabled. `iconify-api.enabled` still turns off the API routes, `@iconify` and `<x-icon>`.

The SVG id counter is now scoped to the request, so SVG ids restart at zero on each request. A long-lived Octane worker no longer carries the counter from one page to the next.

### New in 2.0

Nothing here needs action.

- The `composer-icon-sets` and `composer-collection` sources read icon sets from Composer packages. See [Icon set sources](#icon-set-sources).
- `icon()`, the namespaced function, the facade, `IconSvgRenderer::render()` and `<x-icon>` take a string-backed enum case as well as a string. If your own wrapper (see [Using a different helper name](#using-a-different-helper-name)) types `$name` as `string`, widen it to `string|BackedEnum` to pass enums through.
- Cache keys follow the installed version of each icon set, so updating a set needs no `cache:clear`. See [Icon caching](#icon-caching).
- The opt-in remote fallback fetches icon sets that no source holds from an Iconify API, so a name from a set you did not install can still render. An unlisted prefix, or an uncached icon during an outage, still fails. See [Remote fallback](#remote-fallback).
- A class implementing `IconSetSource` can supply icon sets from anywhere. See [Custom sources](#custom-sources).
- `php artisan about` has an `Iconify` section that lists the package version, the cache store, each source with its prefix count and the state of the remote fallback.

## Upgrading to 1.6

Entries are ordered by how many apps they affect.

### The `inline.helper` config is removed

Detection: your `config/iconify-api.php` still has an `inline.helper` block. Version 1.6 does not act on it, except to warn at boot. If you renamed the helper and nothing else declares that name, boot throws:

```
The iconify-api.inline.helper config was removed in 1.6, so iconify_svg() is no longer declared. Declare iconify_svg() yourself or call icon(), then remove inline.helper from config/iconify-api.php. See https://github.com/abetwothree/laravel-iconify-api#using-a-different-helper-name
```

Every other leftover `inline.helper` block (the defaults, a disabled helper, inline rendering turned off with `inline.enabled => false`, a name that is not a valid PHP function name, or a name something else declares) boots normally and logs this `E_USER_DEPRECATED`. Laravel sends it to the `deprecations` log channel, which is off by default. Set `LOG_DEPRECATIONS_CHANNEL`, for example to `stack`, to see it:

```
The iconify-api.inline.helper config was removed in 1.6 and is ignored; icon() is always declared. Remove inline.helper from config/iconify-api.php. See https://github.com/abetwothree/laravel-iconify-api#upgrading-to-16
```

If your config is cached, delete `bootstrap/cache/config.php` first, because every artisan command (including `config:clear`) boots the package first and would hit the exception again.

If you renamed the helper, write the wrapper from [Using a different helper name](#using-a-different-helper-name). If you kept the defaults, delete the block.

### `inline.enabled = false` no longer turns off `icon()`

Before, `inline.enabled => false` removed the helper. Now `icon()`, the namespaced function and the facade are always available, and `inline.enabled` only controls the Blade component. To stop using the helpers, stop calling them.

### Your own global `icon()` now loses to the package's

Composer loads the package's `icon()` before your app's `files`. A guarded `icon()` in your app is skipped, and an unguarded one fails with `Cannot redeclare function icon()`. Rename it, call the namespaced function or the facade, or require your own before `vendor/autoload.php`. See [Naming and collision safety](#naming-and-collision-safety).

### PHPStan

If you use `phpstan/extension-installer`, do nothing. If your `phpstan.neon` includes `vendor/abetwothree/laravel-iconify-api/extension.neon` by hand, delete that include, because the file is gone and PHPStan fails on it. Also delete any stub you added for `icon()` or for a renamed helper. The functions are autoloaded now, so PHPStan finds them.

### New entry points

`AbeTwoThree\LaravelIconifyApi\icon()` and `LaravelIconifyApi::icon()` are new. Both return the same SVG as the global `icon()`.

## Changelog

See the [CHANGELOG](CHANGELOG.md) for recent changes.

## Contributing

See [CONTRIBUTING](CONTRIBUTING.md).

## Security vulnerabilities

See [our security policy](../../security/policy) for how to report a vulnerability.

## Code quality

The package uses these code quality tools:

- PHPStan 2.x at level 10 for static analysis.
- Laravel Pint for consistent code style.
- PHP Pest for testing.

## Credits

- [Abraham Arango](https://github.com/abetwothree)
- [All Contributors](../../contributors)

## License

The MIT License (MIT). See the [license file](LICENSE.md).
