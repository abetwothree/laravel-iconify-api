<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\IconSets\IconSet;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetLayout;
use AbeTwoThree\LaravelIconifyApi\Tests\TestCase;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

uses(TestCase::class)->afterEach(fn () => removeTemporaryDirectories())->in(__DIR__);

/**
 * The repo's `node_modules` folder, where the Iconify npm packages are installed.
 */
function nodeModulesPath(): string
{
    return dirname(__DIR__).'/node_modules';
}

/**
 * Builds an IconSet value for cache tests that never read its files, so both point at `/dev/null`.
 */
function fakeIconSet(string $prefix = 'mdi', string $version = '1.0.0', string $source = 'npm-icon-sets'): IconSet
{
    return new IconSet($prefix, IconSetLayout::Split, '/dev/null', '/dev/null', $source, $version);
}

/**
 * Replaces the configured icon set sources and drops the v1 `icons_location` shim and any resolved sets.
 *
 * @param  list<array<string, mixed>|string>  $sources
 */
function useIconSources(array $sources): void
{
    config()->set('iconify-api.sources', $sources);
    config()->set('iconify-api.icons_location', null);
    app()->forgetScopedInstances();
}

/**
 * Normalises directory separators so path assertions pass on Windows too.
 */
function normalisePath(string $path): string
{
    return str_replace('\\', '/', $path);
}

/**
 * Makes a unique empty folder that is removed after the test.
 */
function temporaryDirectory(): string
{
    $directory = sys_get_temp_dir().'/iconify-api-'.bin2hex(random_bytes(8));
    mkdir($directory, 0777, true);
    temporaryDirectories($directory);

    return $directory;
}

/**
 * Writes a split icon set folder (`icons.json` and `info.json`) under a root folder.
 *
 * @param  array<string, array<string, mixed>>  $icons  Icon name => icon data, such as `['body' => '<path/>']`.
 */
function writeSplitSet(string $root, string $prefix, array $icons = []): void
{
    mkdir($root.'/'.$prefix, 0777, true);
    file_put_contents($root.'/'.$prefix.'/icons.json', json_encode([
        'prefix' => $prefix,
        'lastModified' => 1,
        'icons' => $icons,
        'aliases' => [],
    ], JSON_THROW_ON_ERROR));
    file_put_contents($root.'/'.$prefix.'/info.json', '{}');
}

/**
 * Writes a combined `{prefix}.json` file into a folder.
 */
function writeCombinedSet(string $root, string $prefix): void
{
    file_put_contents($root.'/'.$prefix.'.json', '{}');
}

/**
 * Runs `php artisan about --only=iconify --json` and returns the Iconify section.
 *
 * @return array<string, mixed>
 */
function iconifyAboutSection(): array
{
    Artisan::call('about', ['--only' => 'iconify', '--json' => true]);

    /** @var array{iconify: array<string, mixed>} $about */
    $about = json_decode(Artisan::output(), true);

    return $about['iconify'];
}

/**
 * Deletes every folder `temporaryDirectory()` made, tolerating folders a test already removed.
 */
function removeTemporaryDirectories(): void
{
    foreach (temporaryDirectories() as $directory) {
        (new Filesystem)->deleteDirectory($directory);
    }

    temporaryDirectories(reset: true);
}

/**
 * Holds the folders made by the current test, adding one when given.
 *
 * @return list<string>
 */
function temporaryDirectories(?string $add = null, bool $reset = false): array
{
    static $directories = [];

    if ($reset) {
        $directories = [];
    } elseif ($add !== null) {
        $directories[] = $add;
    }

    return $directories;
}

/**
 * Every cache key currently held by a store, in insertion order.
 *
 * Reads the backing property rather than calling `ArrayStore::all()`, which only exists
 * in recent Laravel — this package supports 12 and 13, and the lowest-dependency CI
 * job resolves a framework without it.
 *
 * @return array<int, string>
 */
function cachedKeys(string $store = 'array'): array
{
    $storage = new ReflectionProperty(Cache::store($store)->getStore(), 'storage');
    $storage->setAccessible(true);

    /** @var array<string, mixed> $entries */
    $entries = $storage->getValue(Cache::store($store)->getStore());

    return array_keys($entries);
}

/**
 * Decode the `IconifyProviders = {...};` object literal out of a rendered `@iconify` tag.
 *
 * Matching fragments of the JS with `toContain()` can pass against a right-hand side that
 * is not valid JSON at all — that is how a duplicated-object bug went undetected. Decoding
 * it is the only assertion that actually proves the emitted statement is one JSON object.
 * The anchored, non-`window.`-prefixed match skips the `if(!window.IconifyProviders)` guard,
 * which contains the same substring earlier in the string.
 *
 * @return array<string, mixed>
 */
function decodeIconifyProviders(string $rendered): array
{
    preg_match('/^\s*IconifyProviders = (\{.*\});$/ms', $rendered, $matches);

    if (! array_key_exists(1, $matches)) {
        throw new RuntimeException('No IconifyProviders assignment found in rendered output.');
    }

    /** @var array<string, mixed> $decoded */
    $decoded = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);

    return $decoded;
}
