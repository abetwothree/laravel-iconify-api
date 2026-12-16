# Upgrading to 2.0 Guide

Entries come in order of how many apps they affect, most first.

## Laravel 11 is no longer supported

Version 2.0 requires Laravel 13.45 or later, or Laravel 12.x, and PHP 8.4 or later. Upgrade Laravel before you upgrade this package. PHP 8.6 needs Laravel 13.45 or later.

## `icons_location` is replaced by `sources`

This affects you if your published `config/iconify-api.php` still has an `icons_location` key.

Version 2.0 reads icon sets from the ordered `sources` list described in [Icon set sources](https://github.com/abetwothree/laravel-iconify-api#icon-set-sources). Until 3.0, a leftover `icons_location` keeps working. While it is a non-empty string, it replaces the `path` of the `npm-icon-sets` and `npm-collection` sources. Boot then raises this `E_USER_DEPRECATED`:

```
The iconify-api.icons_location config was replaced by iconify-api.sources in 2.0. Its value is still used as the path of the npm sources until 3.0. Move it into iconify-api.sources and remove icons_location from config/iconify-api.php. See https://github.com/abetwothree/laravel-iconify-api#upgrading-to-20
```

Laravel sends it to the `deprecations` log channel, which is off by default, so you see nothing unless `LOG_DEPRECATIONS_CHANNEL` (or a `deprecations` channel) is set.

If you kept the default, `base_path('node_modules')`, delete `icons_location`. Otherwise move its value into the npm sources, then delete it:

```php
'sources' => [
    ['source' => 'composer-icon-sets'],
    ['source' => 'composer-collection'],
    ['source' => 'npm-icon-sets', 'path' => '/path/that/was/in/icons_location'],
    ['source' => 'npm-collection', 'path' => '/path/that/was/in/icons_location'],
],
```

A published config with no `sources` key gets the default list.

## Cache keys changed

Every cache key now holds the icon set's token, so the package never reads v1 entries again. They stay in the cache until it evicts them. Run `php artisan cache:clear` once after upgrading, because v1 found-icon, info and summary entries had no TTL (v1 misses expired after 300 seconds). After that, updating an icon set needs no cache clearing.

## Cached icons now expire after 30 days

The package used to cache found icons, icon set info and icon set summaries forever. They now expire after `found_cache_ttl` seconds, `2592000` (30 days) by default. Set `found_cache_ttl` to `null` for the old behaviour.

## Prefixes holding path or key separators are rejected

The package now treats a prefix that is empty, is a lone `.`, or holds `/`, `\`, `:`, `..` or a control character as a set that does not exist. The API answers `404`, and `icon()` throws `IconSetNotFoundException`. Such a prefix could point outside an icon set folder. No published Iconify set uses one. See [Prefix rules](https://github.com/abetwothree/laravel-iconify-api#prefix-rules).

## An unknown icon set answers 404

The API routes answered `500` for an icon set that is not installed, so every request for a made-up set reached your error tracker. They now answer `404` with `{"error": "Could not find the icons file for the set: {prefix}"}`, the same shape as their other errors.

`icon()`, `<x-icon>` and the facade still throw, unless you turn on the opt-in [remote fallback](https://github.com/abetwothree/laravel-iconify-api#remote-fallback). The exception is now an `AbeTwoThree\LaravelIconifyApi\IconSets\IconSetNotFoundException`, with the same message. It extends `RuntimeException`, so code that catches `Exception` still catches it.

## `enabled = false` no longer breaks `icon()`

The package bound its services at boot, and `iconify-api.enabled => false` skips boot, so `icon()` and the facade threw a `BindingResolutionException`. The package now binds them at register time, and they stay bound when the package is disabled. `iconify-api.enabled` still turns off the API routes, `@iconify` and `<x-icon>`.

The package now scopes the SVG id counter to the request, so SVG ids restart at zero on each request. A long-lived Octane worker no longer carries the counter from one page to the next.

## Package logging is off by default

This affects you if `reject_unsafe_bodies` is on.

Version 1.7 logged a warning on your default log channel each time it skipped an icon with an unsafe body. Version 2.0 writes no log lines until `ICONIFY_API_LOG_CHANNEL`, or `log_channel` in `config/iconify-api.php`, names a channel. Like Laravel's `deprecations` channel, it stays silent unless you set it.

To keep the warning, name a channel:

```env
ICONIFY_API_LOG_CHANNEL=stack
```

It now logs each skipped icon at most once a day. See [Logging](https://github.com/abetwothree/laravel-iconify-api#logging).
