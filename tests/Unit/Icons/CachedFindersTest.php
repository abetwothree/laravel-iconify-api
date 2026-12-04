<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\Cache\CacheRepository;
use AbeTwoThree\LaravelIconifyApi\Data\CachedIcons;
use AbeTwoThree\LaravelIconifyApi\Data\FoundIcons;
use AbeTwoThree\LaravelIconifyApi\Data\IconEntry;
use AbeTwoThree\LaravelIconifyApi\Data\IconSetInfo;
use AbeTwoThree\LaravelIconifyApi\Data\IconSetSummary;
use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconFinder as IconFinderContract;
use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconSetInfoFinder as IconSetInfoFinderContract;
use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconSetInfoSummaryFinder as IconSetInfoSummaryFinderContract;
use AbeTwoThree\LaravelIconifyApi\Icons\IconFinder;
use AbeTwoThree\LaravelIconifyApi\Icons\IconFinderCached;
use AbeTwoThree\LaravelIconifyApi\Icons\IconSetInfoFinder;
use AbeTwoThree\LaravelIconifyApi\Icons\IconSetInfoFinderCached;
use AbeTwoThree\LaravelIconifyApi\Icons\IconSetInfoSummaryFinder;
use AbeTwoThree\LaravelIconifyApi\Icons\IconSetInfoSummaryFinderCached;
use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetResolver as IconSetResolverContract;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSet;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetNotFoundException;

it('covers icon finder cached hit and miss branches', function () {
    $repo = Mockery::mock(CacheRepository::class);
    $finder = Mockery::mock(IconFinder::class);

    $repo->shouldReceive('getIcons')->with(Mockery::type(IconSet::class), ['home'])->once()->andReturn(
        new CachedIcons(new FoundIcons(['home' => new IconEntry(['home' => ['body' => '<path/>']])]), []),
    );

    $finder->shouldNotReceive('find');

    $cached = new IconFinderCached($finder, $repo, fixedResolver(fakeIconSet()));
    $result = $cached->find('mdi', ['home']);

    expect($result)->toBeInstanceOf(FoundIcons::class)
        ->and($result->get('home'))->not->toBeNull();

    $repo2 = Mockery::mock(CacheRepository::class);
    $finder2 = Mockery::mock(IconFinder::class);

    $repo2->shouldReceive('getIcons')->with(Mockery::type(IconSet::class), ['home', 'account'])->once()->andReturn(
        new CachedIcons(new FoundIcons, ['home', 'account']),
    );

    $finder2->shouldReceive('find')->once()->with('mdi', ['home', 'account'])->andReturn(new FoundIcons([
        'home' => new IconEntry(['home' => ['body' => '<path/>']]),
        'account' => new IconEntry(['account' => ['body' => '<path/>']]),
    ]));

    $repo2->shouldReceive('setIcon')->twice();

    $cached2 = new IconFinderCached($finder2, $repo2, fixedResolver(fakeIconSet()));
    $result2 = $cached2->find('mdi', ['home', 'account']);

    expect($result2)->toBeInstanceOf(FoundIcons::class)
        ->and($result2->get('home'))->not->toBeNull()
        ->and($result2->get('account'))->not->toBeNull();
});

it('covers icon set info finder cached hit and miss branches', function () {
    $repo = Mockery::mock(CacheRepository::class);
    $finder = Mockery::mock(IconSetInfoFinder::class);

    $repo->shouldReceive('getIconSetInfo')->with(Mockery::type(IconSet::class))->once()->andReturn(new IconSetInfo('mdi', []));
    $finder->shouldNotReceive('find');

    $cached = new IconSetInfoFinderCached($finder, $repo, fixedResolver(fakeIconSet()));
    expect($cached->find('mdi'))->toEqual(new IconSetInfo('mdi', []));

    $repo2 = Mockery::mock(CacheRepository::class);
    $finder2 = Mockery::mock(IconSetInfoFinder::class);

    $repo2->shouldReceive('getIconSetInfo')->with(Mockery::type(IconSet::class))->once()->andReturn(null);
    $finder2->shouldReceive('find')->with('mdi')->once()->andReturn(new IconSetInfo('mdi', []));
    $repo2->shouldReceive('setIconSetInfo')->with(Mockery::type(IconSet::class), Mockery::on(fn (IconSetInfo $info) => $info->prefix === 'mdi'))->once();

    $cached2 = new IconSetInfoFinderCached($finder2, $repo2, fixedResolver(fakeIconSet()));
    expect($cached2->find('mdi'))->toEqual(new IconSetInfo('mdi', []));
});

it('covers icon set info summary finder cached hit and miss branches', function () {
    $repo = Mockery::mock(CacheRepository::class);
    $finder = Mockery::mock(IconSetInfoSummaryFinder::class);

    $repo->shouldReceive('getIconSetInfoSummary')->with(Mockery::type(IconSet::class))->once()->andReturn(new IconSetSummary('mdi'));
    $finder->shouldNotReceive('find');

    $cached = new IconSetInfoSummaryFinderCached($repo, $finder, fixedResolver(fakeIconSet()));
    expect($cached->find('mdi'))->toEqual(new IconSetSummary('mdi'));

    $repo2 = Mockery::mock(CacheRepository::class);
    $finder2 = Mockery::mock(IconSetInfoSummaryFinder::class);

    $repo2->shouldReceive('getIconSetInfoSummary')->with(Mockery::type(IconSet::class))->once()->andReturn(null);
    $finder2->shouldReceive('find')->with('mdi')->once()->andReturn(new IconSetSummary('mdi'));
    $repo2->shouldReceive('setIconSetInfoSummary')->with(Mockery::type(IconSet::class), Mockery::on(fn (IconSetSummary $summary) => $summary->prefix === 'mdi'))->once();

    $cached2 = new IconSetInfoSummaryFinderCached($repo2, $finder2, fixedResolver(fakeIconSet()));
    expect($cached2->find('mdi'))->toEqual(new IconSetSummary('mdi'));
});

dataset('rejected prefixes', function () {
    foreach (['no-such-set', '../x'] as $prefix) {
        yield "icons, {$prefix}" => [IconFinderContract::class, [$prefix, ['x']]];
        yield "info, {$prefix}" => [IconSetInfoFinderContract::class, [$prefix]];
        yield "summary, {$prefix}" => [IconSetInfoSummaryFinderContract::class, [$prefix]];
    }
});

it('throws and writes nothing to the cache for a prefix the resolver rejects', function (string $contract, array $arguments) {
    config()->set('iconify-api.cache_store', 'array');

    expect(fn () => app($contract)->find(...$arguments))
        ->toThrow(IconSetNotFoundException::class)
        ->and(cachedKeys())->toBe([]);
})->with('rejected prefixes');

it('resolves the set before it reads the cache', function (string $contract, array $arguments) {
    config()->set('iconify-api.cache_store', 'array');

    // Entries under the key a finder would build without resolving first. A finder that reads
    // the cache ahead of the resolver serves them instead of throwing.
    $repository = new CacheRepository;
    $ghost = fakeIconSet((string) $arguments[0]);
    $repository->setIcon($ghost, 'x', iconEntry('x'));
    $repository->setIconSetInfo($ghost, new IconSetInfo('ghost', []));
    $repository->setIconSetInfoSummary($ghost, new IconSetSummary('ghost'));

    expect(fn () => app($contract)->find(...$arguments))->toThrow(IconSetNotFoundException::class);
})->with('rejected prefixes');

it('caches and returns an icon whose name is a number under that name', function () {
    config()->set('iconify-api.cache_store', 'array');
    $root = temporaryDirectory();
    writeSplitSet($root, 'nums', ['24' => ['body' => '<g/>'], 'a' => ['body' => '<path/>']]);
    useIconSources([['source' => 'path', 'path' => $root]]);
    $finder = new IconFinderCached(app(IconFinder::class), new CacheRepository, app(IconSetResolverContract::class));

    $fetched = $finder->find('nums', ['a', '24']);
    $cached = $finder->find('nums', ['24', 'b']);

    expect(array_map('strval', array_keys($fetched->toArray())))->toBe(['a', '24'])
        ->and($fetched->get('24')?->icons)->toBe(['24' => ['body' => '<g/>']])
        ->and(array_map('strval', array_keys($cached->toArray())))->toBe(['24', 'b'])
        ->and($cached->get('24')?->toArray())->toBe($fetched->get('24')?->toArray());
});
