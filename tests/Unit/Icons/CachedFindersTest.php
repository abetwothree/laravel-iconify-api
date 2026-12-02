<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\Cache\CacheRepository;
use AbeTwoThree\LaravelIconifyApi\Icons\IconFinder;
use AbeTwoThree\LaravelIconifyApi\Icons\IconFinderCached;
use AbeTwoThree\LaravelIconifyApi\Icons\IconSetInfoFinder;
use AbeTwoThree\LaravelIconifyApi\Icons\IconSetInfoFinderCached;
use AbeTwoThree\LaravelIconifyApi\Icons\IconSetInfoSummaryFinder;
use AbeTwoThree\LaravelIconifyApi\Icons\IconSetInfoSummaryFinderCached;
use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetResolver as IconSetResolverContract;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSet;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetNotFoundException;

/**
 * A resolver stub answering `mdi` with the fake set.
 */
function mdiResolver(): IconSetResolverContract
{
    $resolver = Mockery::mock(IconSetResolverContract::class);
    $resolver->shouldReceive('resolve')->with('mdi')->andReturn(fakeIconSet());

    return $resolver;
}

it('covers icon finder cached hit and miss branches', function () {
    $repo = Mockery::mock(CacheRepository::class);
    $finder = Mockery::mock(IconFinder::class);

    $repo->shouldReceive('getIcons')->with(Mockery::type(IconSet::class), ['home'])->once()->andReturn([
        'found' => ['home' => ['icons' => ['home' => ['body' => '<path/>']], 'aliases' => []]],
        'not_found' => [],
    ]);

    $finder->shouldNotReceive('find');

    $cached = new IconFinderCached($finder, $repo, mdiResolver());
    expect($cached->find('mdi', ['home']))->toHaveKey('home');

    $repo2 = Mockery::mock(CacheRepository::class);
    $finder2 = Mockery::mock(IconFinder::class);

    $repo2->shouldReceive('getIcons')->with(Mockery::type(IconSet::class), ['home', 'account'])->once()->andReturn([
        'found' => [],
        'not_found' => ['home', 'account'],
    ]);

    $finder2->shouldReceive('find')->once()->with('mdi', ['home', 'account'])->andReturn([
        'home' => ['icons' => ['home' => ['body' => '<path/>']], 'aliases' => []],
        'account' => ['icons' => ['account' => ['body' => '<path/>']], 'aliases' => []],
    ]);

    $repo2->shouldReceive('setIcon')->twice();

    $cached2 = new IconFinderCached($finder2, $repo2, mdiResolver());
    expect($cached2->find('mdi', ['home', 'account']))->toHaveKeys(['home', 'account']);
});

it('covers icon set info finder cached hit and miss branches', function () {
    $repo = Mockery::mock(CacheRepository::class);
    $finder = Mockery::mock(IconSetInfoFinder::class);

    $repo->shouldReceive('getIconSetInfo')->with(Mockery::type(IconSet::class))->once()->andReturn(['prefix' => 'mdi']);
    $finder->shouldNotReceive('find');

    $cached = new IconSetInfoFinderCached($finder, $repo, mdiResolver());
    expect($cached->find('mdi'))->toBe(['prefix' => 'mdi']);

    $repo2 = Mockery::mock(CacheRepository::class);
    $finder2 = Mockery::mock(IconSetInfoFinder::class);

    $repo2->shouldReceive('getIconSetInfo')->with(Mockery::type(IconSet::class))->once()->andReturn(null);
    $finder2->shouldReceive('find')->with('mdi')->once()->andReturn(['prefix' => 'mdi']);
    $repo2->shouldReceive('setIconSetInfo')->with(Mockery::type(IconSet::class), ['prefix' => 'mdi'])->once();

    $cached2 = new IconSetInfoFinderCached($finder2, $repo2, mdiResolver());
    expect($cached2->find('mdi'))->toBe(['prefix' => 'mdi']);
});

it('covers icon set info summary finder cached hit and miss branches', function () {
    $repo = Mockery::mock(CacheRepository::class);
    $finder = Mockery::mock(IconSetInfoSummaryFinder::class);

    $repo->shouldReceive('getIconSetInfoSummary')->with(Mockery::type(IconSet::class))->once()->andReturn(['prefix' => 'mdi']);
    $finder->shouldNotReceive('find');

    $cached = new IconSetInfoSummaryFinderCached($repo, $finder, mdiResolver());
    expect($cached->find('mdi'))->toBe(['prefix' => 'mdi']);

    $repo2 = Mockery::mock(CacheRepository::class);
    $finder2 = Mockery::mock(IconSetInfoSummaryFinder::class);

    $repo2->shouldReceive('getIconSetInfoSummary')->with(Mockery::type(IconSet::class))->once()->andReturn(null);
    $finder2->shouldReceive('find')->with('mdi')->once()->andReturn(['prefix' => 'mdi']);
    $repo2->shouldReceive('setIconSetInfoSummary')->with(Mockery::type(IconSet::class), ['prefix' => 'mdi'])->once();

    $cached2 = new IconSetInfoSummaryFinderCached($repo2, $finder2, mdiResolver());
    expect($cached2->find('mdi'))->toBe(['prefix' => 'mdi']);
});

it('writes nothing to the cache for an unknown prefix', function () {
    config()->set('iconify-api.cache_store', 'array');

    expect(fn () => app(AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconFinder::class)->find('no-such-set', ['x']))
        ->toThrow(IconSetNotFoundException::class)
        ->and(cachedKeys())->toBe([]);
});
