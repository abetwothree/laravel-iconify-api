# Icon set sources

`sources` in `config/iconify-api.php` lists where the package looks for icon sets. Publish the config with
`php artisan vendor:publish --tag=iconify-api-config`. The default list:

```php
'sources' => [
    ['source' => 'npm-icon-sets', 'path' => base_path('node_modules')],
    ['source' => 'npm-collection', 'path' => base_path('node_modules')],
    ['source' => 'composer-icon-sets'],
    ['source' => 'composer-collection'],
],
```

- The first source that holds a prefix wins. Reorder entries to change which copy of a set is read.
- The npm sources need the `path` of the `node_modules` folder that holds the packages.
- A source may appear more than once, for example two `path` sources with different folders. The earlier one
  wins.
- A published config with no `sources` key gets the default list.
- `/iconify/api/collections` and `LaravelIconifyApi::prefixes()` list each prefix once, whichever sources hold it.

## The app's own icon sets

The `path` source reads a plain folder of sets in Iconify's JSON format. Each set is either:

- a folder `{prefix}/icons.json`, with an optional `{prefix}/info.json`, or
- one file `{prefix}.json`, which keeps any info under an `info` key. The info is optional.

The file or folder name is the prefix used in icon names. When a folder holds both forms of one prefix, the
folder wins.

For a brand set delivered as `resources/icons/brand.json`, leave the file where it is and add a `path` source next
to the defaults:

```php
'sources' => [
    ['source' => 'path', 'path' => resource_path('icons')],
    ['source' => 'npm-icon-sets', 'path' => base_path('node_modules')],
    ['source' => 'npm-collection', 'path' => base_path('node_modules')],
    ['source' => 'composer-icon-sets'],
    ['source' => 'composer-collection'],
],
```

Then `<x-icon name="brand:logo" />` renders, the JS components load `brand:logo-mark` through `/iconify/api`, and
`/iconify/api/collections` lists `brand`. No `cache:clear` is needed, because the failed lookups were not cached.

Keep the default entries in the list, or the app's other sets stop resolving. Do not move a custom set into
`node_modules` or point `icons_location` at it: `npm ci` deletes the first, and the second is deprecated and moves
every npm lookup.

The `path` token follows the files' modification times, so an edited set reads fresh entries. Two edits within
one second keep the same token; run `php artisan cache:clear` after a second edit in the same second.

## Custom source classes

To load sets from anywhere else, write a class that implements
`AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetSource` and put its class name in `source`. The container
builds the class and passes the whole config entry to its constructor as `$options`:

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

- `find()` returns `null` for a prefix the source does not hold. `prefixes()` lists every prefix it holds.
- A `Split` set names its `icons.json` and `info.json` separately. A `Combined` set names one file twice.
- The version feeds the cache token. Give it everything that tells one copy of the set from another, such as a
  package version, or a file's modified time and location.

Prefer a `path` source when the sets are files in a folder. A class is for sets that live somewhere a folder
cannot describe.

## Prefix rules

The package rejects a prefix that is empty or a lone `.`, or that holds `/`, `\`, `:`, `..` or a control
character. It treats a rejected prefix as a set that does not exist, so the API answers 404 and `icon()` throws.
A custom source never receives one. Iconify's own name pattern is not applied, so `myIcons` and `my_icons` work.

## Remote fallback

Install the set first. The fallback is the escape hatch for names the app cannot know in advance, such as icons
chosen in a CMS. It is off by default. When on, a set that no source holds is fetched on the server from an Iconify
API, cached, and served by `icon()`, the facade, `<x-icon>` and the `/iconify/api/{prefix}.json` routes.

```php
'remote_fallback' => [
    'enabled' => env('ICONIFY_API_REMOTE_FALLBACK', false),
    'hosts' => ['https://api.iconify.design', 'https://api2.iconify.design'],
    'timeout' => 2,
],
```

- `enabled` must be `true` or `false`; `1` throws an `InvalidArgumentException`.
- `hosts` is a non-empty list of `http` or `https` base URLs with no credentials, query or fragment, tried in order.
  Every host must serve the same icon data, as mirrors do.
  `timeout` is a finite number of seconds per host.
- It applies only to a prefix that no source holds and that a host lists at `{host}/collections`. A made-up prefix
  sends no icon request. It can cause only the `/collections` list refresh: daily, or every `not_found_cache_ttl`
  seconds (60 when that is `0`) while that request fails. An icon missing from an installed set never goes remote.
- Only the prefix and icon names leave the server.
- It needs a cache. `cache_store` of `''` turns it off. An `array` store or `found_cache_ttl` of `0` works but
  fetches far more often.
- Cached remote icons keep serving during an outage. A redrawn icon on Iconify appears after `found_cache_ttl` or
  `php artisan cache:clear`.
- Package logging is off by default. With `log_channel` (`ICONIFY_API_LOG_CHANNEL`) naming a channel from
  `config/logging.php`, each loaded set logs a `notice` once a day that begins
  `Icon set "{prefix}" was loaded from {host} because no configured source holds it.`, and an outage logs a
  `warning` once per outage window. These limits hold across requests only while `cache_store` keeps keys: with a
  `null` driver store, both lines can repeat on every request. Install every prefix the log names through a source
  in `sources`, for example `composer require iconify-set/{prefix}` while `sources` lists `composer-icon-sets`.
- `php artisan about --only=iconify` shows the `Remote fallback` row: `off`, `off (no cache store)`, `on: {hosts}`
  or the config error.
- With it on, add `throttle` to `api_middleware` and set `reject_unsafe_bodies` to `true`: remote bodies are
  third-party content.
- `/iconify/api/collections`, `/iconify/api/collection` and `LaravelIconifyApi::prefixes()` never list remote sets.

## Icon sets you do not fully trust

The package serves and renders icon bodies exactly as the set file has them. A body from a set you do not fully
trust, such as one uploaded by users or delivered by a third party, can contain script.

- `AbeTwoThree\LaravelIconifyApi\Icons\IconBody::isSafe($body)` returns `false` for a body with a `<script>`, an
  `on*` attribute, an `href` that does not start with `#` or `data:image/`, `<foreignObject>`, `<iframe>`,
  `<embed>`, `<object>`, `<noscript>`, `<template>`, `<meta>`, or SMIL animation of `href`. It never changes the
  body and is not an HTML sanitizer.
- `reject_unsafe_bodies` (`ICONIFY_API_REJECT_UNSAFE_BODIES=true`) runs that check on every icon of every set.
  An icon that fails is treated as not found. With `log_channel` set, it logs a `warning` once per icon per day, or
  once per request when `cache_store` is `''` or a `null` driver store. It takes effect without a `cache:clear`.
  The env value must be `true` or `false`; `1` throws an `InvalidArgumentException`.

Every icon in `@iconify/json` passes the check.
