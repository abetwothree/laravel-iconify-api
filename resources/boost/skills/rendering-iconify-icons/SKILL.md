---
name: rendering-iconify-icons
description: >
    Use when adding, changing or debugging icons in a Laravel app that has abetwothree/laravel-iconify-api
    installed: Blade `<x-icon>` or `icon()`, `IconifySet\*` icon enums, the `@iconify` directive, Iconify's Vue,
    React or web components, or installing `iconify-set/*` Composer or `@iconify-json/*` npm icon sets. Also use
    when an icon renders blank, a page fails with "Could not find the icons file for the set", the icon API answers
    404 for a set, icons must not load from api.iconify.design, a CSP blocks icons, a deploy drops node_modules, the
    app needs its own icon set, config still has `icons_location`, or PHP reports "Cannot redeclare function icon()".
compatibility: abetwothree/laravel-iconify-api 2.x (PHP 8.4+, Laravel 12 or 13.45+).
---

# Iconify icons in Laravel

`abetwothree/laravel-iconify-api` renders Iconify icons from one set of data in two ways: as inline SVG on the
server (`<x-icon>`, `icon()`), and as an Iconify API at `/iconify/api` that Iconify's on-demand JS components
call instead of `api.iconify.design`. Both read the icon set's JSON from disk at runtime, on every cache miss.

The package looks for a set in an ordered list of sources and uses the first one that holds its prefix. The default
order is:

1. `npm-icon-sets`: `node_modules/@iconify-json/{prefix}`
2. `npm-collection`: `node_modules/@iconify/json`
3. `composer-icon-sets`: Composer packages of type `iconify-set`, such as `iconify-set/{prefix}`
4. `composer-collection`: the `iconify/json` Composer package

An icon works only where some source holds its set. To change the list, or to serve the app's own sets, read
[references/icon-set-sources.md](references/icon-set-sources.md).

## Pick the entry point

| Rendering from | Use |
| --- | --- |
| Vue, React, Svelte or a web component | Iconify's component (`npm install @iconify/vue`, then `<Icon icon="mdi:github" />`), plus `@iconify` in the root Blade layout. See [On-demand JS components](#on-demand-js-components). |
| A Blade view | `<x-icon name="heroicons:clock" class="size-4" />`, or `<x-icon :name="Heroicons::Clock" />` after `@use('IconifySet\Heroicons')` |
| Blade, as a string | `{!! icon('heroicons:clock', ['class' => 'size-4']) !!}`. Print with `{!! !!}`: `{{ }}` escapes the SVG. |
| PHP code | The facade `AbeTwoThree\LaravelIconifyApi\Facades\LaravelIconifyApi::icon($name, $options)`, or `use function AbeTwoThree\LaravelIconifyApi\icon;` |

`<x-icon>` and `icon()` render on the server. They need no JavaScript and no `@iconify` directive. However, since it renders the SVG on the server, depending on the number of icons and the complexity of the SVGs, this may impact server performance.

Names are `prefix:name`. In Heroicons v2 the bare name is the 24px outline (`heroicons:clock`); filled
variants end in `-solid`, `-20-solid` or `-16-solid`. Every rendered `<svg>` carries
`class="iconify iconify--{provider} iconify--{prefix}"` with your own `class` merged in.

## Icon enums from Composer sets

Each `iconify-set/{prefix}` package ships `IconifySet\{Prefix}`, a string-backed enum with one case per icon. Each
case's value is the `prefix:name` string. `icon()`, the facade, the namespaced function and `<x-icon :name>` all
take a case in place of the string:

```php
use IconifySet\Mdi;

$svg = icon(Mdi::AccountCheck, ['class' => 'size-4']);
```

- The class name is the studly-cased prefix: `mdi` is `Mdi`, `fa6-solid` is `Fa6Solid`, `simple-icons` is
  `SimpleIcons`.
- A case name capitalises each dash-separated part of the icon name, and puts `_` before a part that starts with
  a digit: `heroicons:truck` is `Heroicons::Truck`, `heroicons:academic-cap-16-solid` is
  `Heroicons::AcademicCap_16Solid`.
- To find a case, search the enum file for the string value:
  `grep -n "'heroicons:truck'" vendor/iconify-set/heroicons/src/Heroicons.php`.

When the set is a Composer package, use the enum for a fixed icon. A misspelled case is a PHP error that PHPStan
also reports, while a misspelled string renders nothing and logs nothing. Names that come from data stay strings.
JS components take the string, so pass `Heroicons::Truck->value` to them. An int-backed enum throws an
`InvalidArgumentException`.

## Install one icon set per prefix

Use the package manager the app already uses for icon sets:

1. The app has `iconify-set/*` packages in `composer.json`: run `composer require iconify-set/{prefix}`.
2. The app has `@iconify-json/*` packages in `package.json` and no Composer sets: run
   `npm install @iconify-json/{prefix}`.
3. The app has neither: run `composer require iconify-set/{prefix}`. It brings the enum, and
   `composer install --no-dev` keeps it, so production needs no `node_modules` for icons.

- Install every prefix the app uses, including prefixes used only by JS components. The browser fetches icons
  from `/iconify/api`, and that endpoint reads the set on the server. The JS bundle never imports the set, so a
  Composer set serves Vue and React components too.
- Keep sets in Composer's `require` or npm's `dependencies`, never `require-dev` or `devDependencies`. They are
  runtime data for PHP, and `composer install --no-dev` and `npm prune --omit=dev` remove dev packages.
- The full collections, `iconify/json` and `@iconify/json`, hold every Iconify set and are hundreds of MB. They
  also work; keep one only if the app already uses it.
- A set installed through both npm and Composer is read from npm, the earlier source.
- `GET /iconify/api/collections` lists every installed set. `php artisan about --only=iconify` lists each
  source with how many sets it holds.

## What a missing icon does

| Situation | `icon()` / facade | `<x-icon>` | `GET /iconify/api/{prefix}.json?icons=…` |
| --- | --- | --- | --- |
| Name not in an installed set | `''` | renders nothing | 200, name listed under `not_found` |
| Not an icon name: blank, `:clock`, `heroicons:`, or one word with no colon or dash (`box`) | `''` | renders nothing | n/a |
| No source holds the set, or the prefix is mistyped | throws `IconSetNotFoundException`: `Could not find the icons file for the set: {prefix}` | 500 page (`ViewException`) | 404, `{"error": "Could not find the icons file for the set: {prefix}"}` |

`GET /iconify/api/collection?prefix={prefix}` also answers 404 for a set no source holds. The exception's full
name is `AbeTwoThree\LaravelIconifyApi\IconSets\IconSetNotFoundException`, and it extends `RuntimeException`.

A name without a colon is read as `prefix-name`: `heroicons-clock` works, but `user-circle` looks for a set
called `user` and throws.

A blank icon means a wrong icon name. An exception or 404 that names a set means no source holds that set, or the
prefix is mistyped (`heroicon:clock`). Install the set as described above. If `sources` in
`config/iconify-api.php` points somewhere other than the defaults, put the set where those sources read. The
failed lookup is not cached, so the icon renders on the next request without a `cache:clear`. An icon in a shared
layout takes every page down with it.

With `remote_fallback` on, a set no source holds may load from an Iconify API instead, and the logs name it when
`ICONIFY_API_LOG_CHANNEL` is set; see
[references/icon-set-sources.md](references/icon-set-sources.md#remote-fallback).

## Options

Pass options as Blade attributes or in the `$options` array. Any other key becomes an SVG attribute.

| Option | Effect |
| --- | --- |
| `width`, `height` | Height defaults to `1em` and width follows the aspect ratio. A `size-*` or `w-* h-*` class overrides both. |
| `color` | Emits `style="color: …"`. It affects only icons drawn with `currentColor`, as are most monotone sets, and so does a text colour class. |
| `inline` | Adds `vertical-align: -0.125em`, so the icon sits on the text baseline. |
| `rotate` | Quarter turns: `rotate="90deg"`, or an integer count. |
| `flip`, `h-flip`, `v-flip` | `flip="horizontal"`, or `h-flip="true"` to mirror. |
| `aria-hidden` | Icons get `aria-hidden="true"` by default. Pass `aria-hidden="false"` and an `aria-label` for an icon that carries meaning. |

- Boolean options accept only `true`, `"true"` and integer `1`. Bare `inline`, `h-flip="true"` and
  `:h-flip="$order->isShipped()"` work. `inline="1"` passes the string `"1"`, which silently does nothing.
- `inline` needs an inline formatting context. Tailwind's preflight sets every `svg` to `display: block`, and a
  flex parent ignores `vertical-align`. Inside running text, add `class="inline-block"`. Inside an
  `inline-flex items-center` row, leave `inline` off.
- App-wide defaults go in `inline.defaults` in `config/iconify-api.php`
  (`php artisan vendor:publish --tag=iconify-api-config`).

## On-demand JS components

Put `@iconify` in the root Blade layout's `<head>`, before `@vite`:

```blade
@iconify
@vite(['resources/css/app.css', 'resources/js/app.ts'])
```

`@iconify` prints an inline script that sets `window.IconifyProviders`, pointing Iconify's default provider at
this app's relative `/iconify/api`. Iconify reads that global once, when its module loads. Without the
directive, or with it after `@vite`, the components fall back to `api.iconify.design` and still render, so
nothing looks broken.

The built bundle keeps the string `api.iconify.design` as Iconify's default, so finding it in `public/build`
proves nothing. To check, confirm that the page HTML has the `IconifyProviders` script before the module
scripts, and that `/iconify/api/{prefix}.json?icons=a,b` returns both icons with nothing under `not_found`.

## Content Security Policy

`@iconify` adds the nonce from `Vite::cspNonce()` by itself. An app that calls `Vite::useCspNonce()`, directly
or through spatie/laravel-csp, needs nothing more. For a nonce from anywhere else, pass it: `@iconify($nonce)`.
A missing nonce shows up as an inline script refused by `script-src`, followed by a refused connection to
`api.iconify.design`.

## Caching

Found icons, set info and set summaries stay in Laravel's cache (`cache_store`) for `found_cache_ttl`, 30 days by
default. Misses expire after `not_found_cache_ttl`, 300 seconds.

Every cache key carries a token made from the set's source and installed version (from `remote_fallback.hosts` for a
remotely loaded set). So `composer update` or `npm update` of a set, and moving a set between npm and Composer, read
fresh entries and never serve an old drawing. Do not add `cache:clear` for icon set updates or for zero-downtime
deploys: the package caches no file paths. Old entries age out with `found_cache_ttl`.

Run `php artisan cache:clear` only in these cases:

- Once, after upgrading this package from 1.x. See [references/upgrading-to-2.md](references/upgrading-to-2.md).
- After editing a set served by a `path` source twice within one second. Its token follows file modification
  times, which count whole seconds.

If `cache_store` names a store other than the default, pass it, for example `php artisan cache:clear redis`. A
plain `cache:clear` empties only the default store.

## Production deploys

The set files must exist on the server at runtime. Composer sets in `require` already do: `composer install
--no-dev` installs them. npm sets do not survive a deploy that builds assets and then drops `node_modules`, and
every page with an `<x-icon>` fails. Read [references/deploying.md](references/deploying.md) before changing a
deploy, a Dockerfile or where sets are installed.

## The app already has a global `icon()`

Composer loads the package's `icon()` before the app's own helper files. An unguarded app `icon()` fails with
`Cannot redeclare function icon()`. A `function_exists` guard stops the error but sends every existing call to
the package's `icon(string|BackedEnum $name, array $options = [])`: `icon('box')` renders `''` and
`icon('user', 'text-gray-400')` throws a `TypeError`. Rename the app's helper, for example to `fa_icon()`, and
update its call sites. Code that must not depend on the global name can use the facade or the namespaced
function.

If the app already registers an `<x-icon>` Blade component, the package skips its own. Rename the package's
component with `inline.component.name`.

## Checks

```bash
php artisan about --only=iconify
php artisan tinker --execute="echo \AbeTwoThree\LaravelIconifyApi\Facades\LaravelIconifyApi::icon('mdi:truck-fast');"
curl -s "http://127.0.0.1:8000/iconify/api/mdi.json?icons=truck-fast,github"
curl -s "http://127.0.0.1:8000/iconify/api/collections"
```

The first lists each source and how many sets it holds. The second prints a non-empty `<svg …>`, or throws if no
source holds the set. The third lists both icons, with nothing under `not_found`. The fourth lists the installed
sets.

## References

- [references/deploying.md](references/deploying.md): production deploys, Docker images, zero-downtime releases,
  and switching an app from npm sets to Composer sets.
- [references/icon-set-sources.md](references/icon-set-sources.md): the `sources` config, the app's own icon sets
  (`path` source), custom source classes, prefix rules, the remote fallback, and icon sets you do not fully trust.
- [references/upgrading-to-2.md](references/upgrading-to-2.md): an app moving from 1.x, a config that still has
  `icons_location`, and tests that expect a 500 for a missing set.
