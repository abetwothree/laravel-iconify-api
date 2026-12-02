# Laravel Iconify API & Icon Rendering

[![Latest Version on Packagist](https://img.shields.io/packagist/v/abetwothree/laravel-iconify-api.svg?style=flat-square)](https://packagist.org/packages/abetwothree/laravel-iconify-api)
[![Laravel Compatibility](https://badge.laravel.cloud/badge/abetwothree/laravel-iconify-api)](https://packagist.org/packages/abetwothree/laravel-iconify-api)
[![GitHub Tests Action Status](https://img.shields.io/github/actions/workflow/status/abetwothree/laravel-iconify-api/run-tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/abetwothree/laravel-iconify-api/actions?query=workflow%3Arun-tests+branch%3Amain)
[![GitHub Code Style Action Status](https://img.shields.io/github/actions/workflow/status/abetwothree/laravel-iconify-api/fix-php-code-style-issues.yml?branch=main&label=code%20style&style=flat-square)](https://github.com/abetwothree/laravel-iconify-api/actions?query=workflow%3A"Fix+PHP+code+style+issues"+branch%3Amain)
[![Total Downloads](https://img.shields.io/packagist/dt/abetwothree/laravel-iconify-api.svg?style=flat-square)](https://packagist.org/packages/abetwothree/laravel-iconify-api)

Make your Laravel Application an API for on demand icons using the [Iconify](https://iconify.design/index.html) icon web components.

This Laravel package creates a few API routes for the [Iconify](https://iconify.design/index.html) icons [on demand API](https://iconify.design/docs/icon-components/). It allows you to easily use on demand icons and use your Laravel applicatioin as the Iconify API.

It works similarly to the [Node Iconify API](https://github.com/iconify/api) and is a spiritual successor to their [PHP implementation](https://github.com/iconify/api.php).

On demand icons work great whether you use Livewire, Inertia, or just plain Blade views to render your Laravel application and want to render icons dynamically using a single component.

Additionally, this package provides a convenient way to render Iconify icons inline as SVGs within PHP files or in your Blade views.

## Also By Me

- [Laravel TypeScript Publish Package](https://github.com/abetwothree/laravel-ts-publish)
- [Tolki JS NPM packages](https://github.com/abetwothree/tolki)

## Requirements

- PHP 8.6, 8.5 or 8.4
- Laravel 13.x (13.45 or later) or 12.x

On PHP 8.6, use Laravel 13: Laravel 12 still calls `spl_object_hash()`, which PHP 8.6 deprecates.

## How To Use

Install the package via composer:

```bash
composer require abetwothree/laravel-iconify-api
```

In your core application blade layout file add the following directive in the head section before your application's JS bundle:

```html
@iconify
```

This will configure the [Iconify API](https://iconify.design/docs/api/providers.html#api-config) on demand icons to load the icons from your Laravel application instead of the Iconify API.

If your application sends a Content Security Policy, see [Content Security Policy](#content-security-policy).

By default Icon API routes will work out of the following route path in your Laravel application:

```
/iconify/api
```

The following routes are currently available:

- `/iconify/api/{prefix}.json?icons={icon-prefix}` - Returns icon SVG data for an icon set. Icon prefix can be comma separated for multiple icons.
- `/iconify/api/{prefix}/icons.json?icons={icon-prefix}` - Same as above.
- `/iconify/api/collections` - Returns a list of icon collections available in your application.
- `/iconify/api/collection?prefix={prefix}` - Returns the information for a specific icon collection.

### Error responses

The `icons` parameter must be a single comma separated string. A request that sends it as an array — `?icons[]=home&icons[]=account` — is rejected with a `400` rather than being flattened into a nonsense lookup.

The `prefix` parameter on `/iconify/api/collection` is bound by the same rule: a missing prefix is a `404`, and a prefix sent as an array is a `400`.

On the icon set and `/iconify/api/collection` routes, an icon set that no source holds is a `404`, and so is a prefix the package rejects (see [Prefix rules](#prefix-rules)):

```json
{"error": "Could not find the icons file for the set: not-a-set"}
```

### How To Display Dynamic On-Demand Icons

To display on-demand icons follow the instructions on the [Iconify](https://iconify.design/docs/icon-components/) on demand docs and use any of their component libraries in your Laravel Application.

You also need icon set data installed in your application. Install it with npm or with Composer:

| | One set | Every set |
| --- | --- | --- |
| npm | `npm install @iconify-json/{prefix}` | `npm install @iconify/json` |
| Composer | `composer require iconify-set/{prefix}` | `composer require iconify/json` |

For example, `npm install @iconify-json/heroicons` or `composer require iconify-set/heroicons` installs the Heroicons set. Single sets are recommended, because the full collection installs every Iconify set. The package works with any mix of the four. [Icon Set Sources](#icon-set-sources) explains where it looks and in what order. See Iconify's [icon data docs](https://iconify.design/docs/icons/icon-data.html#sources) for more about the packages.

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

## Real-Time Inline Icon Rendering

In addition to the HTTP API, this package can render icons directly to SVG in PHP for places where you want immediate server-side output.

The icon finding and caching goes through the same process as the HTTP API, ensuring consistent behavior and performance.

### Helper functions and facade

There are three ways to render an icon string. The global helper:

```php
$svg = icon('heroicons:clock');
```

The namespaced function, which shouldn't clash with another `icon()` global method:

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
{!! icon('heroicons:clock') !!}

@use('function AbeTwoThree\LaravelIconifyApi\icon')
{!! icon('heroicons:clock') !!}

{!! LaravelIconifyApi::icon('heroicons:clock') !!}
```

`@use('function …')` needs Laravel 12.11 or later. All three entry points return a raw SVG string, so Blade must print it with `{!! !!}`. `{{ }}` would escape the markup.

They are plain autoloaded code, so PHPStan and your IDE find them without stubs.

The helpers and the facade are always available. `iconify-api.enabled` turns off the API routes, `@iconify` and `<x-icon>`.

Apply SVG attributes:

```php
$svg = icon('heroicons:clock', [
	'class' => 'w-6 h-6',
	'data-slot' => 'icon',
]);
```

### Using a different helper name

Earlier versions renamed the helper through config. That is gone, because a function declared at boot is invisible to static analysis, and declaring it meant writing a file on every boot.

To get a different name, write a thin wrapper in your app:

```php
<?php

use AbeTwoThree\LaravelIconifyApi\Facades\LaravelIconifyApi;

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
		"app/helpers.php"
	]
}
```

and run `composer dump-autoload`.

Don't name the wrapper `icon`. See [Naming and collision safety](#naming-and-collision-safety) for why.

### Blade component

Use the Blade component for direct rendering in views:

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

Keys that are not well-formed attribute names are skipped, which stops a key like `'x onload=alert(1)'` from opening a second live attribute. The check reads the name only, so it is not an XSS filter. Values that are not a string, number, boolean or `__toString()` object are skipped too, and `null`, `false` and `''` produce no attribute rather than an empty one. Boolean `true` renders as `"1"`.

Every icon carries `class="iconify iconify--{provider} iconify--{prefix}"`, with your own `class` merged onto it. `viewBox` is always computed from the icon data.

| Option | Values | Effect |
| --- | --- | --- |
| `width`, `height` | number, CSS length, `auto`, `unset` | Set one and the other follows the aspect ratio. Height defaults to `1em`, so a non-square icon gets a computed width. `auto` uses the icon's own viewBox size. `unset`, `undefined` and `none` omit the attribute, and take the other side with them unless you set it. |
| `color` | any CSS color | Emitted as `style="color: …"`, so it only affects monotone icons, the ones drawn with `currentColor`. A value containing `;`, `{`, `}`, `/*` or `*/` is dropped silently with no fallback. `color-mix(…)` and other functions are fine. |
| `inline` | `true` | Adds `vertical-align: -0.125em` so the icon sits on the text baseline. |
| `rotate` | any integer, `"90deg"`, `"25%"` | Quarter turns, counted mod 4. Units are case-sensitive and untrimmed; anything that misses a whole quarter turn is ignored. |
| `flip` | `"horizontal"`, `"vertical"`, `"horizontal,vertical"` | Setting both is a 180° rotation, and it adds to `rotate`. |
| `hFlip`, `vFlip` | `true` | One axis each. Aliases: `h-flip`, `horizontal-flip`, `horizontalFlip`, and the `v-` equivalents. |
| `aria-hidden` | anything but `true` | Removes the default `aria-hidden="true"`. Also spelled `ariaHidden`. |

Boolean options accept only `true`, `"true"` and integer `1`. Blade passes every attribute as a string, so `<x-icon inline />` and `h-flip="true"` work while `inline="1"` silently does nothing.

A missing or malformed icon name renders an empty string, with no exception and no log entry. An icon set that no source holds is different: `icon()`, `<x-icon>` and the facade throw an `AbeTwoThree\LaravelIconifyApi\IconSets\IconSetNotFoundException`, so a typo in a prefix fails loudly.

```blade
<x-icon name="heroicons:clock" width="32" color="rebeccapurple" inline />
<x-icon name="heroicons:clock" rotate="90deg" h-flip="true" />
```

```php
$svg = icon('heroicons:clock', ['width' => 32, 'color' => 'rebeccapurple', 'inline' => true]);
```

A `style` you supply yourself is always emitted last, so it overrides the `color` and
`inline` styles the package generates.

The framework-only props Iconify's React/Vue/Svelte components accept — `icon`, `mode`,
`ssr`, `onLoad`, `children`, `fallback`, `customise`, `_ref` — are accepted and ignored
rather than emitted as attributes. Alternate render modes (`mode="bg"`, `mode="mask"`)
are not implemented; icons always render as inline `<svg>`.

### Naming and collision safety

Composer loads every dependency's `files` before your app's own, so the package's global `icon()` exists first.

- A guarded `icon()` in your app (wrapped in `if (! function_exists('icon'))`) is skipped silently.
- An unguarded one fails with `Cannot redeclare function icon()`.

To keep your own `icon()`, pick one of these:

- Name your function something else. See [Using a different helper name](#using-a-different-helper-name).
- Call the namespaced function or the facade, which never collide.
- Require your own `icon()` before `vendor/autoload.php` in `public/index.php`, `artisan` and your PHPUnit bootstrap. The package's declaration then sees yours and steps aside. This does not cover Laravel Octane, whose worker loads `vendor/autoload.php` itself. Under Octane, use another name or the namespaced function.

If another package also declares a global `icon()`, whichever Composer loads first wins, but only when that package guards its declaration with `function_exists`. An unguarded one fails with `Cannot redeclare function icon()`. The namespaced function and the facade are unambiguous.

If your app already has a Blade component with the same name, this package skips registering its own and leaves existing behavior untouched.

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

Values from `defaults` are applied to every rendered icon. Per-icon options (helper or Blade attributes) override matching keys, except `class`, which is merged. Render options such as `width`, `height`, `rotate`, `flip`, `inline` and `color` are honoured here too, not just plain SVG attributes.

## Untrusted Icon Sets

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

## Icon Set Sources

The package looks for an icon set in an ordered list of sources and uses the first one that holds its prefix. The default order is:

1. `npm-icon-sets`: single npm sets, `node_modules/@iconify-json/{prefix}`.
2. `npm-collection`: the full npm collection, `node_modules/@iconify/json`.
3. `composer-icon-sets`: Composer packages of type `iconify-set`, such as `iconify-set/{prefix}`.
4. `composer-collection`: the full Composer collection, `iconify/json`.

So a set installed through both npm and Composer is read from npm. `/iconify/api/collections` and `LaravelIconifyApi::prefixes()` list each prefix once, whichever sources hold it.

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

A rejected prefix is treated as a set that does not exist. The package checks it before any source sees it, so a custom source never receives one. Iconify's own name pattern is not applied, so a hand-made set may use a prefix such as `myIcons` or `my_icons`.

## Advanced Configuration

To configure the package, you can publish the config file using the following command:

```bash
php artisan vendor:publish --tag="iconify-api-config"
```

This will publish a `iconify-api.php` file in your `config` directory. You can then configure the package to your liking.

For advanced setting details, please see the [config file](config/iconify-api.php).

If you update your configuration file, make sure to break your application cache with the following commands:

```bash
php artisan config:clear
php artisan cache:clear
php artisan view:clear
```

## Icon Caching

This package caches icon data through Laravel's cache as icons are requested, so only the icons your application uses get stored. Set `cache_store` in `config/iconify-api.php` to pick a store, or leave it unset to use your default.

Cache keys follow the installed icon set. Each key carries a short token derived from the set's source and version, so `npm update`, a Composer update, or a move from npm to Composer reads fresh entries and a redrawn icon never serves its old body. You do not need `php artisan cache:clear` after updating an icon set. For a set read from a `path` source, which has no package version, the token follows the modification times of the set's `icons.json` and `info.json` (or of the single `{prefix}.json` file) and where that file is. Two folders that serve one prefix never share entries. The times count to the second, so two redraws within one second keep the same token. If you edit a set again within the second it was cached, run `php artisan cache:clear`.

Found icons, icon set info and icon set summaries expire after 30 days (`2592000` seconds), which lets entries of old versions age out. Change that with `found_cache_ttl`, set it to `null` to keep them forever, or set it to `0` to skip caching them.

Misses expire after 300 seconds, since any name a caller invents produces one. Change that with `not_found_cache_ttl`, or set it to `0` to skip caching misses. The API routes also cap how many icons one request may ask for with `max_icons_per_request` (200 by default, `0` for no limit); anything over the cap gets a `400`.

Cache keys look like `{cache_key_prefix}:{icon-set-prefix}:{token}:icon:{shape-version}:{icon-name}`, with `meta:info` or `meta:summary` in place of `icon:{shape-version}:{icon-name}` for icon set metadata. While `reject_unsafe_bodies` is on, `{shape-version}` is `2s` instead of `2`. A name that a cache key cannot hold, one carrying a space or running past 128 bytes, is replaced by a SHA-256 hash. No published icon set has such a name. Any key, icon or metadata, that would run past 250 bytes once the cache store adds its own prefix becomes `{cache_key_prefix}:h:{hash}`, which keeps it within memcached's limit and the `database` store's key column.

## Missing Features

The MVP of this package was to provide an API for on demand icons in your Laravel Application. A few API endpoints that currently exist on the Node JS package that are missing in this package and will be added in future releases:

- [ ] Return icon data in in JSONP callback format.
- [ ] List icons in a collection.
- [ ] List icons categorized in a collection.
- [ ] Search endpoint for icons.
- [ ] Keywords endpoint for icons.

## Upgrading to 2.0

Entries are ordered by how many apps they affect.

### Laravel 11 is no longer supported

Version 2.0 requires Laravel 13.45 or later, or Laravel 12.x, and PHP 8.4 or later. Upgrade Laravel before you upgrade this package. PHP 8.6 needs Laravel 13.45 or later.

### `icons_location` is replaced by `sources`

Detection: your published `config/iconify-api.php` still has an `icons_location` key.

Version 2.0 reads icon sets from the ordered `sources` list described in [Icon Set Sources](#icon-set-sources). Until 3.0, a leftover `icons_location` keeps working: while it is a non-empty string, it replaces the `path` of the `npm-icon-sets` and `npm-collection` sources. Boot then raises this `E_USER_DEPRECATED`:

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

A prefix that is empty, is a lone `.`, or holds `/`, `\`, `:`, `..` or a control character, is now treated as a set that does not exist: the API answers `404`, and `icon()` throws `IconSetNotFoundException`. Such a prefix could point outside an icon set folder. No published Iconify set uses one. See [Prefix rules](#prefix-rules).

### An unknown icon set answers 404

The API routes answered `500` for an icon set that is not installed, so every request for a made-up set reached your error tracker. They now answer `404` with `{"error": "Could not find the icons file for the set: {prefix}"}`, the shape of their other errors.

`icon()`, `<x-icon>` and the facade still throw. The exception is now an `AbeTwoThree\LaravelIconifyApi\IconSets\IconSetNotFoundException`, with the same message. It extends `RuntimeException`, so code that catches `Exception` still catches it.

### Removed and changed extension points

These are gone:

- `LaravelIconifyApi::iconsLocation()`, `fullSetLocation()`, `fullSetsJsonLocation()`, `singleSetLocation()` and `singleSetJsonLocation()`.
- The static properties `LaravelIconifyApi::$fullSetFolder` and `LaravelIconifyApi::$singleSetFolder`.
- The `AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconSetsFileFinder` contract and its `Icons\IconSetsFileFinder` and `Icons\IconSetsFileFinderCached` classes.
- `CacheRepository::getFileSet()` and `setFileSet()`. The package no longer caches file paths, so a deploy into a new release folder is read at once. Old `meta:file:*` cache entries are never read again, and `php artisan cache:clear` drops them.

These changed:

- The `CacheRepository` methods `getIcons()`, `setIcon()`, `getIconSetInfo()`, `setIconSetInfo()`, `getIconSetInfoSummary()` and `setIconSetInfoSummary()` take an `AbeTwoThree\LaravelIconifyApi\IconSets\IconSet` where they took a prefix string.
- `IconFinder`, `IconSetInfoFinder` and `IconSetInfoSummaryFinder` take an `AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetResolver` instead of the file finder, and the cached finders take the resolver as their last constructor argument. To find where a set lives, resolve that contract and call `resolve($prefix)`: the `IconSet` it returns holds `iconsFile` and `infoFile`.
- `LaravelIconifyApi::prefixes()` stays, and now lists the prefixes of every source.
- The `TIconSetInfo` PHPStan type now marks every key but `prefix` optional, because a set may ship no info, and types each of them `mixed`, because the info is not validated. `prefix` is always a string: when the info names none, or one that is not a string, it is the requested prefix.
- In the `TIconResponse` and `TIconSetInfoSummary` PHPStan types, `lastModified` changed from a required `int` to an optional `int|float|string`, because the package copies it only when the set's JSON holds a truthy one.

### `enabled = false` no longer breaks `icon()`

The package bound its services at boot, and `iconify-api.enabled => false` skips boot, so `icon()` and the facade threw a `BindingResolutionException`. The services are now bound at register time and stay bound when the package is disabled. `iconify-api.enabled` still turns off the API routes, `@iconify` and `<x-icon>`.

The SVG id counter is now scoped to the request, so SVG ids restart at zero on each request. A long-lived Octane worker no longer carries the counter from one page to the next.

### New in 2.0

Nothing here needs action.

- Composer icon sets: the `composer-icon-sets` and `composer-collection` sources read sets from Composer packages. See [Icon Set Sources](#icon-set-sources).
- String-backed enums: `icon()`, the namespaced function, the facade, `IconSvgRenderer::render()` and `<x-icon>` take a string-backed enum case as well as a string. If your own wrapper (see [Using a different helper name](#using-a-different-helper-name)) types `$name` as `string`, widen it to `string|BackedEnum` to pass enums through.
- Caches that clear themselves: cache keys follow the installed version of each icon set, so updating a set needs no `cache:clear`. See [Icon Caching](#icon-caching).
- Custom sources: a class implementing `IconSetSource` can supply icon sets from anywhere. See [Custom sources](#custom-sources).
- An `Iconify` section in `php artisan about` lists the package version, the cache store and each source with its prefix count.

## Upgrading to 1.6

Entries are ordered by how many apps they affect.

### The `inline.helper` config is removed

Detection: your `config/iconify-api.php` still has an `inline.helper` block. Version 1.6 does not act on it, except to warn at boot. If you renamed the helper and nothing else declares that name, boot throws:

```
The iconify-api.inline.helper config was removed in 1.6, so iconify_svg() is no longer declared. Declare iconify_svg() yourself or call icon(), then remove inline.helper from config/iconify-api.php. See https://github.com/abetwothree/laravel-iconify-api#using-a-different-helper-name
```

Every other leftover `inline.helper` block (the defaults, a disabled helper, inline rendering turned off with `inline.enabled => false`, a name that is not a valid PHP function name, or a name something else declares) boots normally and logs this `E_USER_DEPRECATED`. Laravel sends it to the `deprecations` log channel, which is off by default: set `LOG_DEPRECATIONS_CHANNEL` (for example `stack`) to see it:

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

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## Contributing

Please see [CONTRIBUTING](CONTRIBUTING.md) for details.

## Security Vulnerabilities

Please review [our security policy](../../security/policy) on how to report security vulnerabilities.

## Code Quality

This package uses the following code quality tools:

- PHPStan 2.x at level 10 for static analysis.
- Laravel Pint for consistent code style.
- PHP Pest for testing.

## Credits

- [Abraham Arango](https://github.com/abetwothree)
- [All Contributors](../../contributors)

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
