# Upgrading an app from 1.x to 2.0

Work through every step. Each one names how to detect whether it applies.

## 1. Laravel and PHP

Version 2.0 needs PHP 8.4 or later, and Laravel 12.x or Laravel 13.45 or later. PHP 8.6 needs Laravel 13.45 or
later. Upgrade Laravel before this package.

## 2. Move `icons_location` into `sources`

Detection: the published `config/iconify-api.php` has an `icons_location` key.

Until 3.0, a leftover non-empty `icons_location` still works: it replaces the `path` of the `npm-icon-sets` and
`npm-collection` sources, and boot raises an `E_USER_DEPRECATED` notice. Laravel sends that notice to the
`deprecations` log channel, which is off by default, so nothing visible warns about it. Move the value anyway.

- If it is the default, `base_path('node_modules')`, delete the key.
- Otherwise, move the value into the `path` of both npm sources, keep the Composer sources, and delete the key.
  Folders laid out as `{value}/@iconify-json/{prefix}` keep working unchanged:

```php
'sources' => [
    ['source' => 'npm-icon-sets', 'path' => resource_path('iconify')],
    ['source' => 'npm-collection', 'path' => resource_path('iconify')],
    ['source' => 'composer-icon-sets'],
    ['source' => 'composer-collection'],
],
```

If the config has no `sources` key yet, add it. A config without one gets the default list, which reads
`node_modules` and ignores a custom folder once `icons_location` is gone.

## 3. Clear the icon cache once

Run `php artisan cache:clear` once after deploying 2.0. Pass the store if `cache_store` names a non-default one,
for example `php artisan cache:clear redis`. Version 1.x entries had no expiry, and 2.0 never reads them again.

## 4. Remove icon cache clears from scripts

Detection: a deploy or update script runs `cache:clear` after `npm update`, `composer update` or a set copy, or on
every release, for icons.

Version 2.0 cache keys follow each set's installed version, and the package no longer caches file paths, so
updating a set or deploying into a new folder needs no clear. Remove the step if icons were its only reason. Keep
it if the script clears the cache for something else.

## 5. Update tests and monitoring for 404

Detection: a test or alert expects a 500 from the icon API for a set that is not installed.

The API now answers 404 with `{"error": "Could not find the icons file for the set: {prefix}"}` on
`/iconify/api/{prefix}.json`, `/iconify/api/{prefix}/icons.json` and `/iconify/api/collection?prefix=…`.

```php
$this->get('/iconify/api/not-a-set.json?icons=x')
    ->assertNotFound()
    ->assertJson(['error' => 'Could not find the icons file for the set: not-a-set']);
```

`icon()`, `<x-icon>` and the facade still throw, now an
`AbeTwoThree\LaravelIconifyApi\IconSets\IconSetNotFoundException` with the same message. It extends
`RuntimeException`, so code that catches `Exception` still catches it.

A prefix that is empty, a lone `.`, or holds `/`, `\`, `:`, `..` or a control character is now treated as a
missing set.

## 6. Code that used removed extension points

Detection: app code does any of these.

- Calls `LaravelIconifyApi::iconsLocation()`, `fullSetLocation()`, `fullSetsJsonLocation()`, `singleSetLocation()`,
  `singleSetJsonLocation()`, or reads the static `$fullSetFolder` and `$singleSetFolder`.
- Uses `Icons\Contracts\IconSetsFileFinder`, `Icons\IconSetsFileFinder` or `Icons\IconSetsFileFinderCached`.
- Calls `CacheRepository::getFileSet()` or `setFileSet()`.
- Reads the arrays `IconFinder::find()`, `IconFinder::findInData()`, `RemoteIconSets::find()` or
  `CacheRepository::getIcons()` returned, or calls `setIcon()` or `IconDataResolver::resolve()` with an array.
- Implements the `IconFinder`, `IconSetInfoFinder` or `IconSetInfoSummaryFinder` contract.
- Calls `summarize()`, `IconDataResponse::get()`, `RemoteIconSets::summary()`, `CollectionInfo::get()` or
  `CollectionsInfo::get()`, or the `CacheRepository` info and summary getters and setters.
- Calls `CacheRepository::getRemotePrefixList()` or `setRemotePrefixList()`, or `RemoteIconSetClient::icons()`.
- Calls `IconifySvgBuilder::build()`.
- Imports the `TIconData`, `TFoundIcons`, `TIconSetInfoSummary`, `TIconSetInfo`, `TIconInfoCollection`,
  `TIconResponse`, `TRemotePrefixList` or `TRemoteFetch` PHPStan type.
- Subclasses `IconFinder`, `IconDataResolver`, `IconDataResponse`, `IconSetInfoSummaryFinder`, `RemoteIconSets`,
  `IconSvgRenderer` or `ComposerIconSetsSource` and overrides or calls a protected member that changed (see the last
  paragraph of this step).
- Builds `IconFinder` or `RemoteIconSets` with `new`, or overrides either constructor.

To find where a set lives, resolve `AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetResolver` and call
`resolve($prefix)`. The returned `IconSet` has `iconsFile` and `infoFile`. The `CacheRepository` icon and info
methods now take that `IconSet` where they took a prefix string.

`IconFinder::find()`, `IconFinder::findInData()` and `RemoteIconSets::find()` return an
`AbeTwoThree\LaravelIconifyApi\Data\FoundIcons` of `IconEntry` objects. `CacheRepository::getIcons()` returns
`CachedIcons`, whose `missing` lists the names that weren't cached. `setIcon()` takes an `IconEntry`.
`IconDataResolver::resolve()` takes an `IconEntry`. A custom `IconFinder` must return `FoundIcons`. The `TIconData` and
`TFoundIcons` PHPStan types are gone from `Icons\Contracts\IconFinder`. Use `IconEntry` (shape `TIconEntryArray`) and
`FoundIcons` instead.

`IconSetInfoFinder::find()`, `CollectionInfo::get()` and each value of `CollectionsInfo::get()` return an
`AbeTwoThree\LaravelIconifyApi\Data\IconSetInfo`. Its `prefix` is always a string: when the info names none, or one that
is not a string, it is the requested prefix. Its `info` array holds every key the set's info has, unvalidated.
`CollectionsInfo::get()` returns an array keyed by `array-key`, because a digits-only prefix becomes an int key, so read
the prefix from `$info->prefix`, not from the key. A custom `IconSetInfoFinder` must return `IconSetInfo`. The
`CacheRepository` info getter and setter use `IconSetInfo`. The `TIconSetInfo` and `TIconInfoCollection` PHPStan types
are gone.

`IconSetInfoSummaryFinder::find()`, `summarize()` and `RemoteIconSets::summary()` return an
`AbeTwoThree\LaravelIconifyApi\Data\IconSetSummary`, and `IconDataResponse::get()` returns an `IconResponse`. A custom
`IconSetInfoSummaryFinder` must return `IconSetSummary`. Their `TIconSetInfoSummary` and `TIconResponse` PHPStan types
are gone. `lastModified` is null when the set has no truthy one, where the array left the key out. The `CacheRepository`
summary getter and setter use `IconSetSummary`. `summarize()` drops a root value its field cannot hold, such as a
boolean `width`, where it used to copy it, so `/iconify/api/{prefix}.json` now leaves that key out for a malformed set.

`CacheRepository::getRemotePrefixList()` returns an `AbeTwoThree\LaravelIconifyApi\Data\RemotePrefixList`, and
`setRemotePrefixList()` now takes `(string $hostsToken, RemotePrefixList $list)` where it took
`(string $hostsToken, array $prefixes, int $refreshAfter)`. The list holds `prefixes` and `refreshAfter`. The
`TRemotePrefixList` PHPStan type is gone from `CachesRemoteState`. `RemoteIconSetClient::icons()` returns an
`AbeTwoThree\LaravelIconifyApi\Data\RemoteIconSetResponse` with `host` and `data` properties, where it returned an array
with those keys.

`IconifySvgBuilder::build()` returns an `AbeTwoThree\LaravelIconifyApi\Data\IconBuildResult` with `attributes`,
`viewBox` and `body` properties, where it returned an array with those keys. `json_encode()` and `toArray()` give the
old array. In `IconSvgRenderer`, `parseIconName()` returns an `IconName` (`provider`, `prefix`, `name`), and
`buildAutomaticClasses()` and `buildSvg()` take one as an argument. In `ComposerIconSetsSource`, `installed()` returns
`InstalledIconSetPackage` objects (`package`, `path`, `prefix`), and `$installed` holds them. These protected members
used arrays.

Subclasses meet these protected changes. In `IconFinder`, `appendAliasChain()` takes `array &$icons, array &$aliases`
where it took `array &$iconResponse`, and `hasUnsafeBody()` takes an `IconEntry`. In `IconDataResolver`,
`resolveChain()` takes an `IconEntry`. In `IconDataResponse`, `flattenIconResponse()` takes
`(IconSetSummary $summary, FoundIcons $found)` and returns an `IconResponse`, and `iconsUnderRoot()` takes
`(IconEntry $entry, IconSetSummary $summary)`. In `RemoteIconSets`, `fetch()` returns a `?FetchedIconSet` (`data` and
`summary`) where it returned an array, `unfetched()` returns `FoundIcons`, `rememberFallbackSummary()` takes
`FoundIcons`, and `$summaries` and `$fallbackSummaries` hold `IconSetSummary` objects. The protected constant
`IconSetInfoSummaryFinder::PROPS_TO_COPY` is gone, and so is the `TRemoteFetch` PHPStan type.

`IconFinder` and `RemoteIconSets` take an `AbeTwoThree\LaravelIconifyApi\Logging\PackageLogger` as a new last
constructor argument. Resolve them from the container instead of building them with `new`. A subclass that overrides
the constructor must accept the logger and pass it to `parent::__construct()`, or drop the override.

## 7. Smaller changes

- Found icons, set info and set summaries now expire after `found_cache_ttl`, 30 days. Set it to `null` to keep
  them forever, as 1.x did.
- An app wrapper helper typed `string $name` must widen to `string|BackedEnum $name` to pass icon enums through.
- `iconify-api.enabled = false` no longer breaks `icon()` and the facade.
- Package logging is off by default. 1.7 logged a warning for each icon `reject_unsafe_bodies` skipped; set
  `ICONIFY_API_LOG_CHANNEL` to a channel to keep it, now at most once per icon per day. That limit needs a cache
  store that keeps keys: with `cache_store` of `''` or a `null` driver store, it repeats on every request.

## 8. Check

```bash
php artisan about --only=iconify
curl -s "http://127.0.0.1:8000/iconify/api/collections"
```

Each source that should hold sets shows a count above 0, and the collections list has every prefix the app uses.
