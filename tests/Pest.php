<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\Data\FoundIcons;
use AbeTwoThree\LaravelIconifyApi\Data\IconEntry;
use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetResolver as IconSetResolverContract;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSet;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetLayout;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetNotFoundException;
use AbeTwoThree\LaravelIconifyApi\Tests\TestCase;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;
use Monolog\LogRecord;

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
 * A resolver that knows exactly one set and throws for every other prefix.
 */
function fixedResolver(IconSet $set): IconSetResolverContract
{
    return new class($set) implements IconSetResolverContract
    {
        /**
         * Holds the one set this resolver answers for.
         */
        public function __construct(private readonly IconSet $set) {}

        /**
         * Answers with the set for its own prefix, and throws for any other.
         */
        public function resolve(string $prefix): IconSet
        {
            return $prefix === $this->set->prefix ? $this->set : throw IconSetNotFoundException::forPrefix($prefix);
        }

        /**
         * Lists the one prefix this resolver knows.
         *
         * @return list<string>
         */
        public function prefixes(): array
        {
            return [$this->set->prefix];
        }
    };
}

/**
 * An icon entry for one name, as the finder returns it.
 */
function iconEntry(string $name): IconEntry
{
    return new IconEntry([$name => ['body' => '<path />']], [], []);
}

/**
 * An icon entry built from the array shape the cache stores.
 *
 * @param  array<string, mixed>  $entry
 */
function entryFrom(array $entry): IconEntry
{
    return IconEntry::fromArray($entry) ?? throw new LogicException('Malformed entry.');
}

/**
 * Found icons built from entries written in the cache's array shape.
 *
 * @param  array<array-key, array<string, mixed>>  $entries  Entries keyed by requested name.
 */
function foundIcons(array $entries): FoundIcons
{
    return new FoundIcons(array_map(entryFrom(...), $entries));
}

/**
 * The cache token of the installed set for a prefix, as the cached finders derive it.
 */
function tokenFor(string $prefix): string
{
    return app(IconSetResolverContract::class)->resolve($prefix)->cacheToken();
}

/**
 * Writes `@iconify-json/brand` under a root folder, with one `star` icon whose body is the given path data.
 */
function writeBrandSet(string $root, string $pathData, string $version): void
{
    $directory = $root.'/@iconify-json/brand';
    File::ensureDirectoryExists($directory);
    file_put_contents($directory.'/icons.json', json_encode([
        'prefix' => 'brand',
        'lastModified' => 1,
        'icons' => ['star' => ['body' => '<path d="'.$pathData.'"/>']],
        'aliases' => [],
        'width' => 24,
        'height' => 24,
    ], JSON_THROW_ON_ERROR));
    file_put_contents($directory.'/info.json', '{}');
    file_put_contents($directory.'/package.json', json_encode(['version' => $version], JSON_THROW_ON_ERROR));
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
 * Runs the callback and returns what it threw, failing the test when it throws nothing.
 */
function thrownBy(Closure $callback): Throwable
{
    try {
        $callback();
    } catch (Throwable $e) {
        return $e;
    }

    test()->fail('Expected an exception.');
}

/**
 * Counts the recorded requests whose URL contains the given text.
 */
function requestsTo(string $needle): int
{
    return collect(Http::recorded())->filter(fn (array $pair) => str_contains($pair[0]->url(), $needle))->count();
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

/**
 * Routes package logs to a fresh in-memory channel on the array cache store, and returns the handler recording it.
 *
 * Call it before resolving anything that logs: the logger reads its channel when it is built.
 */
function capturePackageLogs(): TestHandler
{
    config()->set('logging.channels.iconify-test', ['driver' => 'monolog', 'handler' => TestHandler::class]);
    config()->set('iconify-api.log_channel', 'iconify-test');
    config()->set('iconify-api.cache_store', 'array');

    $handler = Log::channel('iconify-test')->getLogger()->getHandlers()[0];

    if (! $handler instanceof TestHandler) {
        throw new RuntimeException('The iconify-test channel did not build a TestHandler.');
    }

    return $handler;
}

/**
 * The level, message and context of each line a captured channel recorded, oldest first.
 *
 * @return list<array{0: string, 1: string, 2: array<mixed>}>
 */
function loggedLines(TestHandler $handler): array
{
    return array_map(
        fn (LogRecord $record): array => [$record->level->toPsrLogLevel(), $record->message, $record->context],
        $handler->getRecords(),
    );
}

/**
 * Collects every line written from now on, on any channel, so a test can assert that nothing was logged.
 *
 * @return ArrayObject<int, MessageLogged>
 */
function listenForAnyLogLine(): ArrayObject
{
    /** @var ArrayObject<int, MessageLogged> $lines */
    $lines = new ArrayObject;
    Event::listen(MessageLogged::class, fn (MessageLogged $event) => $lines->append($event));

    return $lines;
}
