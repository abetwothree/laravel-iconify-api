<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\Cache\CacheRepository;
use AbeTwoThree\LaravelIconifyApi\Data\CachedIcons;
use AbeTwoThree\LaravelIconifyApi\Data\IconSetInfo;
use AbeTwoThree\LaravelIconifyApi\Data\IconSetSummary;
use AbeTwoThree\LaravelIconifyApi\Data\RemotePrefixList;
use AbeTwoThree\LaravelIconifyApi\Icons\IconFinder;
use AbeTwoThree\LaravelIconifyApi\Icons\IconFinderCached;
use Illuminate\Cache\ArrayStore;
use Illuminate\Support\Facades\Cache;

it('covers cache repository traits getters and setters', function () {
    config()->set('iconify-api.cache_store', 'array');
    config()->set('cache.default', 'array');
    config()->set('iconify-api.cache_key_prefix', 'iconify-icons');

    $repo = new CacheRepository;

    $iconSetInfo = [
        'prefix' => 'mdi',
        'name' => 'Material Design Icons',
    ];

    $set = fakeIconSet();

    $repo->setIconSetInfo($set, new IconSetInfo('mdi', $iconSetInfo));
    expect($repo->getIconSetInfo($set)?->toArray())->toBe($iconSetInfo);

    Cache::store('array')->put('iconify-icons:mdi:'.$set->cacheToken().':meta:info', 'not-array');
    expect($repo->getIconSetInfo($set))->toBeNull();

    $summary = new IconSetSummary('mdi', lastModified: 1);

    $repo->setIconSetInfoSummary($set, $summary);
    expect($repo->getIconSetInfoSummary($set)?->toArray())->toBe($summary->toArray());

    Cache::store('array')->put('iconify-icons:mdi:'.$set->cacheToken().':meta:summary', 'not-array');
    expect($repo->getIconSetInfoSummary($set))->toBeNull();

    $iconData = [
        'icons' => ['home' => ['body' => '<path />']],
        'aliases' => [],
        'defaults' => [],
    ];

    $repo->setIcon($set, 'home', entryFrom($iconData));

    $icons = $repo->getIcons($set, ['home', 'missing']);
    expect($icons)->toBeInstanceOf(CachedIcons::class)
        ->and($icons->found->get('home'))->not->toBeNull()
        ->and($icons->missing)->toBe(['missing']);
});

it('serves a cached icon written without the optional defaults key', function () {
    config()->set('iconify-api.cache_store', 'array');
    config()->set('cache.default', 'array');
    config()->set('iconify-api.cache_key_prefix', 'iconify-icons');

    $repo = new CacheRepository;

    // `defaults` is optional by contract, so a finder that omits it must still cache.
    $entry = [
        'icons' => ['no-defaults' => ['body' => '<path />']],
        'aliases' => [],
    ];

    $repo->setIcon(fakeIconSet('test'), 'no-defaults', entryFrom($entry));

    $result = $repo->getIcons(fakeIconSet('test'), ['no-defaults']);

    expect($result->found->toArray())->toBe(['no-defaults' => $entry]);
    expect($result->missing)->toBe([]);
});

it('expires a cached miss while a cached hit outlives the miss ttl', function () {
    config()->set('iconify-api.cache_store', 'array');
    config()->set('cache.default', 'array');
    config()->set('iconify-api.cache_key_prefix', 'iconify-icons');
    config()->set('iconify-api.not_found_cache_ttl', 300);

    $repo = new CacheRepository;

    $repo->setIcon(fakeIconSet('test'), 'junk', entryFrom([
        'icons' => [],
        'aliases' => [],
        'defaults' => [],
        'not_found' => ['junk'],
    ]));

    $repo->setIcon(fakeIconSet('test'), 'real', entryFrom([
        'icons' => ['real' => ['body' => '<path />']],
        'aliases' => [],
        'defaults' => [],
    ]));

    $before = $repo->getIcons(fakeIconSet('test'), ['junk', 'real'])->found;

    expect($before->get('junk'))->not->toBeNull()
        ->and($before->get('real'))->not->toBeNull();

    test()->travel(301)->seconds();

    $after = $repo->getIcons(fakeIconSet('test'), ['junk', 'real']);

    expect($after->found->get('real'))->not->toBeNull()
        ->and($after->missing)->toBe(['junk']);
});

it('does not cache a miss at all when the ttl is zero', function () {
    config()->set('iconify-api.cache_store', 'array');
    config()->set('cache.default', 'array');
    config()->set('iconify-api.cache_key_prefix', 'iconify-icons');
    config()->set('iconify-api.not_found_cache_ttl', 0);

    $repo = new CacheRepository;

    $repo->setIcon(fakeIconSet('test'), 'junk', entryFrom([
        'icons' => [],
        'aliases' => [],
        'defaults' => [],
        'not_found' => ['junk'],
    ]));

    expect($repo->getIcons(fakeIconSet('test'), ['junk'])->missing)->toBe(['junk']);
    expect(cachedKeys())->toBe([]);
});

it('caches an icon whose name a cache key cannot hold', function () {
    config()->set('iconify-api.cache_store', 'array');
    config()->set('cache.default', 'array');
    config()->set('iconify-api.cache_key_prefix', 'iconify-icons');

    $repo = new CacheRepository;

    // A hand-authored set may use any of these. Memcached rejects a key holding a
    // space or a control character outright, and caps the key at 250 bytes.
    $handSet = fakeIconSet('hand-authored');
    $names = [
        'a space',
        "a\nnewline",
        'a:colon',
        'a/slash',
        'ünïcøde',
        str_repeat('x', 129),
    ];

    $entries = [];

    foreach ($names as $name) {
        $entries[$name] = [
            'icons' => [$name => ['body' => "<path d=\"{$name}\" />"]],
            'aliases' => [],
            'defaults' => [],
        ];

        $repo->setIcon($handSet, $name, entryFrom($entries[$name]));
    }

    $expected = array_map(
        static fn (string $name): string => 'iconify-icons:hand-authored:'.$handSet->cacheToken().':icon:2:h:'.hash('sha256', $name),
        $names,
    );

    // One key per name, all hashed, none of them equal to another.
    expect(cachedKeys())->toBe($expected)
        ->and(array_unique($expected))->toHaveCount(count($names));

    // And every one of them reads back as itself.
    $result = $repo->getIcons($handSet, $names);

    expect($result->found->toArray())->toBe($entries)
        ->and($result->missing)->toBe([]);
});

it('keeps writing the name itself for every name a cache key can hold', function () {
    config()->set('iconify-api.cache_store', 'array');
    config()->set('cache.default', 'array');
    config()->set('iconify-api.cache_key_prefix', 'iconify-icons');

    $repo = new CacheRepository;

    // The longest name in the 235 sets bundled with `@iconify/json` is 99 bytes, so
    // the documented key format still describes every entry a real icon set writes.
    $set = fakeIconSet();
    $names = ['home', 'account-circle', '24-hours', str_repeat('x', 128)];

    foreach ($names as $name) {
        $repo->setIcon($set, $name, entryFrom([
            'icons' => [$name => ['body' => '<path />']],
            'aliases' => [],
            'defaults' => [],
        ]));
    }

    expect(cachedKeys())->toBe([
        'iconify-icons:mdi:'.$set->cacheToken().':icon:2:home',
        'iconify-icons:mdi:'.$set->cacheToken().':icon:2:account-circle',
        'iconify-icons:mdi:'.$set->cacheToken().':icon:2:24-hours',
        'iconify-icons:mdi:'.$set->cacheToken().':icon:2:'.str_repeat('x', 128),
    ]);
});

/**
 * Points the package at an array store that reports a store prefix of the given length.
 */
function usePrefixedArrayStore(int $prefixBytes): void
{
    Cache::extend('prefixed-array', fn () => Cache::repository(new class($prefixBytes) extends ArrayStore
    {
        /**
         * Keeps the length of the store prefix to report.
         */
        public function __construct(private int $prefixBytes)
        {
            parent::__construct();
        }

        /**
         * Reports a store prefix of the chosen length.
         */
        public function getPrefix(): string
        {
            return str_repeat('p', $this->prefixBytes);
        }
    }));
    config()->set('cache.stores.prefixed', ['driver' => 'prefixed-array']);
    config()->set('iconify-api.cache_store', 'prefixed');
    config()->set('iconify-api.cache_key_prefix', 'iconify-icons');
}

it('hashes an icon key the store prefix would push past the cache key limit', function () {
    usePrefixedArrayStore(60);

    $repo = new CacheRepository;
    $set = fakeIconSet('fluent-emoji-high-contrast');
    $long = str_repeat('x', 128);
    $repo->setIcon($set, $long, iconEntry($long));
    $repo->setIcon($set, 'home', iconEntry('home'));
    $written = 'iconify-icons:fluent-emoji-high-contrast:'.$set->cacheToken().':icon:2:';

    // 60 bytes of store prefix and 193 of key would make 253, over memcached's 250.
    expect(cachedKeys('prefixed'))->toBe(['iconify-icons:h:'.hash('sha256', $written.$long), $written.'home'])
        ->and(array_keys($repo->getIcons($set, [$long, 'home'])->found->toArray()))->toBe([$long, 'home']);

    foreach (cachedKeys('prefixed') as $key) {
        expect(strlen(str_repeat('p', 60).$key))->toBeLessThanOrEqual(250);
    }
});

it('hashes icon set metadata keys the store prefix would push past the cache key limit', function () {
    usePrefixedArrayStore(60);

    $repo = new CacheRepository;
    $prefix = str_repeat('x', 150);
    $set = fakeIconSet($prefix);
    $repo->setIconSetInfo($set, new IconSetInfo('hand', ['name' => 'Hand-authored']));
    $repo->setIconSetInfoSummary($set, new IconSetSummary('hand', provider: 'authored'));
    $written = 'iconify-icons:'.$prefix.':'.$set->cacheToken().':meta:';

    // 60 bytes of store prefix and 191 of info key would make 251, over memcached's 250.
    expect(cachedKeys('prefixed'))->toBe([
        'iconify-icons:h:'.hash('sha256', $written.'info'),
        'iconify-icons:h:'.hash('sha256', $written.'summary'),
    ])
        ->and($repo->getIconSetInfo($set)?->toArray())->toBe(['name' => 'Hand-authored', 'prefix' => 'hand'])
        ->and($repo->getIconSetInfoSummary($set)?->toArray())->toBe((new IconSetSummary('hand', provider: 'authored'))->toArray());

    foreach (cachedKeys('prefixed') as $key) {
        expect(strlen(str_repeat('p', 60).$key))->toBeLessThanOrEqual(250);
    }
});

it('serves an icon with a hashed key from the cache instead of the finder', function () {
    config()->set('iconify-api.cache_store', 'array');
    config()->set('cache.default', 'array');
    config()->set('iconify-api.cache_key_prefix', 'iconify-icons');

    $name = 'hand authored';

    $entry = [
        'icons' => [$name => ['body' => '<path />']],
        'aliases' => [],
        'defaults' => [],
    ];

    $finder = Mockery::mock(IconFinder::class);
    $finder->shouldReceive('find')->once()->with('hand-authored', [$name])->andReturn(foundIcons([$name => $entry]));

    $cached = new IconFinderCached($finder, new CacheRepository, fixedResolver(fakeIconSet('hand-authored')));

    expect($cached->find('hand-authored', [$name])->toArray())->toBe([$name => $entry]);

    // The second call must be a cache hit: `find()` is mocked `once()`, so reaching
    // the inner finder again fails the test.
    expect($cached->find('hand-authored', [$name])->toArray())->toBe([$name => $entry]);
});

it('treats an entry cached under an older shape version as a miss', function () {
    config()->set('iconify-api.cache_store', 'array');
    config()->set('cache.default', 'array');
    config()->set('iconify-api.cache_key_prefix', 'iconify-icons');

    $repo = new CacheRepository;

    // Written by a release before the shape version was introduced.
    Cache::store('array')->put('iconify-icons:test:stale', [
        'icons' => ['stale' => ['body' => '<path />']],
        'aliases' => [],
    ]);

    $result = $repo->getIcons(fakeIconSet('test'), ['stale']);

    expect($result->found->isEmpty())->toBeTrue();
    expect($result->missing)->toBe(['stale']);
});

it('keys icons on the reject_unsafe_bodies switch', function (bool $switch, string $expectedKey) {
    config()->set('iconify-api.cache_store', 'array');
    config()->set('cache.default', 'array');
    config()->set('iconify-api.cache_key_prefix', 'iconify-icons');
    config()->set('iconify-api.reject_unsafe_bodies', $switch);

    (new CacheRepository)->setIcon(fakeIconSet(), 'home', entryFrom([
        'icons' => ['home' => ['body' => '<path />']],
        'aliases' => [],
        'defaults' => [],
    ]));

    expect(cachedKeys())->toBe(['iconify-icons:mdi:'.fakeIconSet()->cacheToken().':'.$expectedKey]);
})->with([
    'switch off keeps the existing key' => [false, 'icon:2:home'],
    'switch on uses its own key space' => [true, 'icon:2s:home'],
]);

it('misses after the set version changes', function () {
    config()->set('iconify-api.cache_store', 'array');
    $repo = new CacheRepository;

    $repo->setIcon(fakeIconSet(version: '1.0.0'), 'home', iconEntry('home'));

    expect($repo->getIcons(fakeIconSet(version: '1.0.0'), ['home'])->found->get('home'))->not->toBeNull()
        ->and($repo->getIcons(fakeIconSet(version: '1.0.1'), ['home'])->missing)->toBe(['home']);
});

it('misses after the set moves source at the same version', function () {
    config()->set('iconify-api.cache_store', 'array');
    $repo = new CacheRepository;

    $repo->setIcon(fakeIconSet(source: 'npm-icon-sets'), 'home', iconEntry('home'));

    expect($repo->getIcons(fakeIconSet(source: 'composer-icon-sets'), ['home'])->missing)->toBe(['home']);
});

it('never builds a v2 icon key equal to the v1 key for the same prefix and name', function (string $version, string $source) {
    config()->set('iconify-api.cache_store', 'array');
    config()->set('iconify-api.cache_key_prefix', 'iconify-icons');

    (new CacheRepository)->setIcon(fakeIconSet('mdi', $version, $source), 'home', iconEntry('home'));

    expect(cachedKeys())->toHaveCount(1)
        ->not->toContain('iconify-icons:mdi:icon:2:home');
})->with([
    'npm' => ['1.0.0', 'npm-icon-sets'],
    'composer' => ['2.3.4', 'composer-collection'],
    'path mtime' => ['mtime:1700000000', 'path'],
]);

it('expires found entries after found_cache_ttl', function () {
    config()->set('iconify-api.cache_store', 'array');
    $repo = new CacheRepository;
    $set = fakeIconSet();

    $repo->setIcon($set, 'home', iconEntry('home'));
    $repo->setIconSetInfo($set, new IconSetInfo('mdi', []));
    $repo->setIconSetInfoSummary($set, new IconSetSummary('mdi'));

    expect($repo->getIcons($set, ['home'])->found->get('home'))->not->toBeNull()
        ->and($repo->getIconSetInfo($set))->not->toBeNull()
        ->and($repo->getIconSetInfoSummary($set))->not->toBeNull();

    test()->travel(2592001)->seconds();

    expect($repo->getIcons($set, ['home'])->missing)->toBe(['home'])
        ->and($repo->getIconSetInfo($set))->toBeNull()
        ->and($repo->getIconSetInfoSummary($set))->toBeNull();
});

it('keeps found entries forever when found_cache_ttl is null', function () {
    config()->set('iconify-api.cache_store', 'array');
    config()->set('iconify-api.found_cache_ttl', null);
    $repo = new CacheRepository;

    $repo->setIcon(fakeIconSet(), 'home', iconEntry('home'));

    test()->travel(10)->years();

    expect($repo->getIcons(fakeIconSet(), ['home'])->found->get('home'))->not->toBeNull();
});

it('does not store found entries when found_cache_ttl is zero', function () {
    config()->set('iconify-api.cache_store', 'array');
    config()->set('iconify-api.found_cache_ttl', 0);
    $repo = new CacheRepository;
    $set = fakeIconSet();

    $repo->setIcon($set, 'home', iconEntry('home'));
    $repo->setIconSetInfo($set, new IconSetInfo('mdi', []));
    $repo->setIconSetInfoSummary($set, new IconSetSummary('mdi'));

    expect(cachedKeys())->toBe([]);
});

it('reads every entry back when the app forbids cached objects', function () {
    // Laravel 13's app default. Testbench leaves it unset, so nothing else in the suite runs with it.
    config()->set('cache.serializable_classes', false);
    config()->set('iconify-api.cache_store', 'file');
    Cache::purge('file');
    Cache::store('file')->clear();

    $repo = new CacheRepository;
    $set = fakeIconSet();

    try {
        $repo->setIcon($set, 'home', iconEntry('home'));
        $repo->setIconSetInfo($set, new IconSetInfo('mdi', ['name' => 'Material']));
        $repo->setIconSetInfoSummary($set, new IconSetSummary('mdi', lastModified: 1));

        expect($repo->getIcons($set, ['home'])->found->toArray())->toBe(['home' => iconEntry('home')->toArray()])
            ->and($repo->getIconSetInfo($set)?->toArray())->toBe(['name' => 'Material', 'prefix' => 'mdi'])
            ->and($repo->getIconSetInfoSummary($set)?->toArray())->toBe(['prefix' => 'mdi', 'lastModified' => 1]);
    } finally {
        Cache::store('file')->clear();
    }
});

it('raises the same exception for a bad found_cache_ttl as for a bad not_found_cache_ttl', function (string $key, array $entry) {
    config()->set('iconify-api.cache_store', 'array');
    config()->set($key, 'abc');

    expect(fn () => (new CacheRepository)->setIcon(fakeIconSet(), 'home', entryFrom($entry)))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'found' => ['iconify-api.found_cache_ttl', ['icons' => ['home' => ['body' => '<path />']], 'aliases' => [], 'defaults' => []]],
    'not found' => ['iconify-api.not_found_cache_ttl', ['icons' => [], 'aliases' => [], 'defaults' => [], 'not_found' => ['home']]],
]);

it('reads not_found_cache_ttl on every write, not once when the repository is built', function () {
    config()->set('iconify-api.cache_store', 'array');
    config()->set('iconify-api.not_found_cache_ttl', 0);
    $repo = new CacheRepository;
    $miss = ['icons' => [], 'aliases' => [], 'defaults' => [], 'not_found' => ['junk']];

    $repo->setIcon(fakeIconSet(), 'junk', entryFrom($miss));
    expect(cachedKeys())->toBe([]);

    config()->set('iconify-api.not_found_cache_ttl', 300);
    $repo->setIcon(fakeIconSet(), 'junk', entryFrom($miss));

    expect(cachedKeys())->toHaveCount(1);
});

it('stores the remote prefix list forever and reads a malformed one as missing', function () {
    config()->set('iconify-api.cache_store', 'array');
    $repo = new CacheRepository;

    $repo->setRemotePrefixList('abc123', new RemotePrefixList(['lucide', 'mdi'], 1700000000));

    expect(cachedKeys())->toBe(['iconify-icons:remote:abc123:prefixes'])
        ->and($repo->getRemotePrefixList('other'))->toBeNull();

    test()->travel(10)->years();

    expect($repo->getRemotePrefixList('abc123')?->toArray())->toBe(['prefixes' => ['lucide', 'mdi'], 'refresh_after' => 1700000000]);

    $repo->setRemotePrefixList('abc123', $repo->getRemotePrefixList('abc123') ?? throw new LogicException('missing'));

    expect(Cache::store('array')->get('iconify-icons:remote:abc123:prefixes'))
        ->toBe(['prefixes' => ['lucide', 'mdi'], 'refresh_after' => 1700000000]);

    $malformed = [
        'not an array' => 'lucide',
        'no refresh time' => ['prefixes' => ['lucide']],
        'no prefixes' => ['refresh_after' => 1],
        'string refresh time' => ['prefixes' => ['lucide'], 'refresh_after' => '1'],
        'prefixes not an array' => ['prefixes' => 'lucide', 'refresh_after' => 1],
        'prefixes not a list' => ['prefixes' => ['a' => 'lucide'], 'refresh_after' => 1],
        'non-string prefix' => ['prefixes' => ['lucide', 1], 'refresh_after' => 1],
    ];

    foreach ($malformed as $label => $value) {
        Cache::store('array')->forever('iconify-icons:remote:abc123:prefixes', $value);

        expect($repo->getRemotePrefixList('abc123'))->toBeNull($label);
    }
});

it('keeps the outage marker for the miss ttl, or 60 seconds when that is zero', function (int $missTtl, int $lifetime) {
    config()->set('iconify-api.cache_store', 'array');
    config()->set('iconify-api.not_found_cache_ttl', $missTtl);
    test()->freezeSecond();
    $repo = new CacheRepository;

    $repo->markRemoteHostsUnavailable('abc123');

    expect($repo->remoteHostsUnavailable('abc123'))->toBeTrue()
        ->and($repo->remoteHostsUnavailable('other'))->toBeFalse()
        ->and(cachedKeys())->toBe(['iconify-icons:remote:abc123:unavailable']);

    test()->travel($lifetime - 1)->seconds();
    expect($repo->remoteHostsUnavailable('abc123'))->toBeTrue();

    test()->travel(1)->seconds();
    expect($repo->remoteHostsUnavailable('abc123'))->toBeFalse();
})->with([
    'miss ttl' => [300, 300],
    'zero miss ttl' => [0, 60],
    'negative miss ttl' => [-5, 60],
]);

it('reads an icon entry written in today\'s array shape and writes the same array back', function () {
    config()->set('iconify-api.cache_store', 'array');
    $set = fakeIconSet();
    $stored = ['icons' => ['home' => ['body' => '<path/>']], 'aliases' => [], 'defaults' => ['width' => 24]];
    $repository = app(CacheRepository::class);
    $key = (fn () => $this->iconKey($set, 'home'))->call($repository);

    Cache::store('array')->put($key, $stored);
    $entry = $repository->getIcons($set, ['home'])->found->get('home');
    $repository->setIcon($set, 'home', $entry);

    expect(Cache::store('array')->get($key))->toBe($stored);
});

it('reads a malformed cached icon as missing for that name only', function () {
    config()->set('iconify-api.cache_store', 'array');
    $set = fakeIconSet();
    $repository = app(CacheRepository::class);
    $key = fn (string $name) => (fn () => $this->iconKey($set, $name))->call($repository);

    Cache::store('array')->put($key('bad'), ['icons' => 'x']);
    Cache::store('array')->put($key('good'), ['icons' => ['good' => ['body' => '<path/>']], 'aliases' => []]);
    $cached = $repository->getIcons($set, ['good', 'bad']);

    expect($cached->found->get('good'))->not->toBeNull()
        ->and($cached->found)->toHaveCount(1)
        ->and($cached->missing)->toBe(['bad']);
});

it('reads a cached icon whose icon or alias value has the wrong type as missing for that name only', function () {
    config()->set('iconify-api.cache_store', 'array');
    $set = fakeIconSet();
    $repository = app(CacheRepository::class);
    $key = fn (string $name) => (fn () => $this->iconKey($set, $name))->call($repository);

    Cache::store('array')->put($key('home'), ['icons' => ['home' => 'broken'], 'aliases' => []]);
    Cache::store('array')->put($key('link'), ['icons' => [], 'aliases' => ['link' => ['parent' => 5]]]);
    Cache::store('array')->put($key('good'), ['icons' => ['good' => ['body' => '<path/>']], 'aliases' => []]);
    $cached = $repository->getIcons($set, ['good', 'home', 'link']);

    expect($cached->found)->toHaveCount(1)
        ->and($cached->found->get('good'))->not->toBeNull()
        ->and($cached->missing)->toBe(['home', 'link']);
});

it('reads a summary written in today\'s array shape and writes the same array back', function () {
    config()->set('iconify-api.cache_store', 'array');
    $set = fakeIconSet();
    $stored = ['prefix' => 'mdi', 'lastModified' => 1, 'left' => -2, 'width' => 24, 'provider' => 'p'];
    $repository = app(CacheRepository::class);
    $key = (fn () => $this->iconSetInfoSummaryKey($set))->call($repository);

    Cache::store('array')->put($key, $stored);
    $summary = $repository->getIconSetInfoSummary($set);
    $repository->setIconSetInfoSummary($set, $summary ?? throw new LogicException('Summary not read.'));

    expect(Cache::store('array')->get($key))->toBe($stored);
});

it('reads a malformed cached summary as a miss', function (mixed $stored) {
    config()->set('iconify-api.cache_store', 'array');
    $set = fakeIconSet();
    $repository = app(CacheRepository::class);
    $key = (fn () => $this->iconSetInfoSummaryKey($set))->call($repository);

    Cache::store('array')->put($key, $stored);

    expect($repository->getIconSetInfoSummary($set))->toBeNull();
})->with([
    'no prefix' => [['width' => 24]],
    'wrong typed width' => [['prefix' => 'mdi', 'width' => [24]]],
]);

it('reads an info written in today\'s array shape and writes the same array back', function () {
    config()->set('iconify-api.cache_store', 'array');
    $set = fakeIconSet();
    $stored = ['name' => 'Material', 'prefix' => 'mdi', 'displayHeight' => 18, 'samples' => ['home']];
    $repository = app(CacheRepository::class);
    $key = (fn () => $this->iconSetInfoKey($set))->call($repository);

    Cache::store('array')->put($key, $stored);
    $info = $repository->getIconSetInfo($set);
    $repository->setIconSetInfo($set, $info ?? throw new LogicException('Info not read.'));

    expect(Cache::store('array')->get($key))->toBe($stored);
});

it('reads a malformed cached info as a miss', function (mixed $stored) {
    config()->set('iconify-api.cache_store', 'array');
    $set = fakeIconSet();
    $repository = app(CacheRepository::class);
    $key = (fn () => $this->iconSetInfoKey($set))->call($repository);

    Cache::store('array')->put($key, $stored);

    expect($repository->getIconSetInfo($set))->toBeNull();
})->with([
    'no prefix' => [['name' => 'Material']],
    'prefix not a string' => [['prefix' => 5]],
    'not an array' => ['not-array'],
]);
