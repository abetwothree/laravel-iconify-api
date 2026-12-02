<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetResolver as IconSetResolverContract;
use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\InstalledPackages as InstalledPackagesContract;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetNotFoundException;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetResolver;
use AbeTwoThree\LaravelIconifyApi\Tests\Fixtures\Composer\FakeInstalledPackages;
use AbeTwoThree\LaravelIconifyApi\Tests\Fixtures\Sources\FixedIconSetSource;
use AbeTwoThree\LaravelIconifyApi\Tests\Fixtures\Sources\MislabelledIconSetSource;
use Illuminate\Filesystem\Filesystem;

it('uses the default order', function () {
    $resolver = app(IconSetResolverContract::class);

    expect($resolver->resolve('mdi')->source)->toBe('npm-icon-sets')
        ->and($resolver->resolve('lucide')->source)->toBe('npm-collection');
});

it('tries sources in the configured order', function () {
    useIconSources([
        ['source' => 'npm-collection', 'path' => nodeModulesPath()],
        ['source' => 'npm-icon-sets', 'path' => nodeModulesPath()],
    ]);

    expect(app(IconSetResolverContract::class)->resolve('mdi')->source)->toBe('npm-collection');
});

it('reaches a composer single set when npm lacks it', function () {
    useIconSources([
        ['source' => 'npm-icon-sets', 'path' => temporaryDirectory()],
        ['source' => 'composer-icon-sets'],
        ['source' => 'composer-collection'],
    ]);

    expect(app(IconSetResolverContract::class)->resolve('heroicons')->source)->toBe('composer-icon-sets');
});

it('prefers the npm collection over a composer single set', function () {
    useIconSources([
        ['source' => 'npm-icon-sets', 'path' => temporaryDirectory()],
        ['source' => 'npm-collection', 'path' => nodeModulesPath()],
        ['source' => 'composer-icon-sets'],
        ['source' => 'composer-collection'],
    ]);

    expect(app(IconSetResolverContract::class)->resolve('heroicons')->source)->toBe('npm-collection');
});

it('lets composer win after reordering', function () {
    useIconSources([
        ['source' => 'composer-icon-sets'],
        ['source' => 'npm-icon-sets', 'path' => nodeModulesPath()],
    ]);

    expect(app(IconSetResolverContract::class)->resolve('heroicons')->source)->toBe('composer-icon-sets');
});

it('reaches the composer collection last', function () {
    app()->instance(InstalledPackagesContract::class, new FakeInstalledPackages([
        'iconify/json' => ['path' => nodeModulesPath().'/@iconify/json', 'version' => '2.0.0', 'type' => 'library'],
    ]));
    useIconSources([['source' => 'composer-icon-sets'], ['source' => 'composer-collection']]);

    expect(app(IconSetResolverContract::class)->resolve('lucide')->source)->toBe('composer-collection');
});

it('lets the first of two sources of the same type win', function () {
    $first = temporaryDirectory();
    $second = temporaryDirectory();
    writeSplitSet($first, 'brand');
    writeSplitSet($second, 'brand');
    writeSplitSet($second, 'other');
    useIconSources([['source' => 'path', 'path' => $first], ['source' => 'path', 'path' => $second]]);
    $resolver = app(IconSetResolverContract::class);

    expect(normalisePath($resolver->resolve('brand')->iconsFile))->toBe(normalisePath($first).'/brand/icons.json')
        ->and(normalisePath($resolver->resolve('other')->iconsFile))->toBe(normalisePath($second).'/other/icons.json');
});

it('throws for an unknown prefix', fn () => expect(fn () => app(IconSetResolverContract::class)->resolve('not-a-set'))
    ->toThrow(IconSetNotFoundException::class, 'Could not find the icons file for the set: not-a-set'));

it('rejects a prefix that could leave the source folder', function () {
    $root = temporaryDirectory();
    mkdir($root.'/sources');
    writeSplitSet($root, 'outside');
    useIconSources([['source' => 'path', 'path' => $root.'/sources']]);

    expect(fn () => app(IconSetResolverContract::class)->resolve('../outside'))
        ->toThrow(IconSetNotFoundException::class);
});

it('rejects unsafe prefixes', function (string $prefix) {
    expect(IconSetResolver::isSafePrefix($prefix))->toBeFalse()
        ->and(fn () => app(IconSetResolverContract::class)->resolve($prefix))
        ->toThrow(IconSetNotFoundException::class);
})->with(['', '.', '..', 'a/b', 'a\\b', 'a:b', "a\0b", "a\nb", "a\x7Fb"]);

it('accepts hand-authored prefixes upstream would not fetch', function (string $prefix) {
    $root = temporaryDirectory();
    writeSplitSet($root, $prefix);
    useIconSources([['source' => 'path', 'path' => $root]]);

    expect(IconSetResolver::isSafePrefix($prefix))->toBeTrue()
        ->and(app(IconSetResolverContract::class)->resolve($prefix)->prefix)->toBe($prefix);
})->with(['myIcons', 'my_icons']);

it('lists every prefix once, sorted as strings', function () {
    $npm = temporaryDirectory();
    $collection = temporaryDirectory();
    writeSplitSet($npm.'/@iconify-json', '1e2');
    mkdir($collection.'/@iconify/json/json', 0777, true);

    foreach (['100', '9', '1e2'] as $prefix) {
        writeCombinedSet($collection.'/@iconify/json/json', $prefix);
    }

    useIconSources([
        ['source' => 'npm-icon-sets', 'path' => $npm],
        ['source' => 'npm-collection', 'path' => $collection],
    ]);

    expect(app(IconSetResolverContract::class)->prefixes())->toBe(['100', '1e2', '9']);
});

it('drops listed names that are not safe prefixes', function () {
    $root = temporaryDirectory();
    writeCombinedSet($root, 'bad..name');
    writeCombinedSet($root, 'good');
    useIconSources([['source' => 'path', 'path' => $root]]);

    expect(app(IconSetResolverContract::class)->prefixes())->toBe(['good']);
});

it('picks up a set installed after the first listing', function () {
    $root = temporaryDirectory();
    useIconSources([['source' => 'path', 'path' => $root]]);
    $resolver = app(IconSetResolverContract::class);

    expect($resolver->prefixes())->toBe([]);

    writeSplitSet($root, 'brand');

    expect($resolver->prefixes())->toContain('brand');
});

it('remembers a resolved set until the scoped instances reset', function () {
    $root = temporaryDirectory();
    writeSplitSet($root, 'brand');
    useIconSources([['source' => 'path', 'path' => $root]]);
    $resolver = app(IconSetResolverContract::class);
    $first = $resolver->resolve('brand');

    (new Filesystem)->deleteDirectory($root.'/brand');

    expect($resolver->resolve('brand'))->toBe($first);

    app()->forgetScopedInstances();

    expect(fn () => app(IconSetResolverContract::class)->resolve('brand'))
        ->toThrow(IconSetNotFoundException::class);
});

it('does not remember a miss', function () {
    $root = temporaryDirectory();
    useIconSources([['source' => 'path', 'path' => $root]]);
    $resolver = app(IconSetResolverContract::class);

    expect(fn () => $resolver->resolve('brand'))->toThrow(IconSetNotFoundException::class);

    writeSplitSet($root, 'brand');

    expect($resolver->resolve('brand')->prefix)->toBe('brand');
});

it('filters unsafe prefixes a custom source lists', function () {
    useIconSources([['source' => FixedIconSetSource::class, 'prefixes' => ['good', 'bad..name', '..', 'a/b']]]);

    expect(app(IconSetResolverContract::class)->prefixes())->toBe(['good']);
});

it('never asks a custom source for an unsafe prefix', function (string $prefix) {
    useIconSources([['source' => FixedIconSetSource::class, 'prefixes' => ['good', '..', 'a/b']]]);

    expect(fn () => app(IconSetResolverContract::class)->resolve($prefix))
        ->toThrow(IconSetNotFoundException::class);
})->with(['..', 'a/b']);

it('is one instance per request and a fresh one after the scoped reset', function () {
    $resolver = app(IconSetResolverContract::class);

    expect(app(IconSetResolverContract::class))->toBe($resolver);

    app()->forgetScopedInstances();

    expect(app(IconSetResolverContract::class))->not->toBe($resolver);
});

it('ships the four default sources in order', function () {
    /** @var array{sources: list<array{source: string}>} $config */
    $config = require dirname(__DIR__, 3).'/config/iconify-api.php';

    expect(array_column($config['sources'], 'source'))
        ->toBe(['npm-icon-sets', 'npm-collection', 'composer-icon-sets', 'composer-collection']);
});

it('treats a set whose prefix differs from the one asked for as a miss and tries the next source', function (string $returned) {
    $root = temporaryDirectory();
    writeSplitSet($root, 'brand');
    useIconSources([
        ['source' => MislabelledIconSetSource::class, 'returns' => $returned],
        ['source' => 'path', 'path' => $root],
    ]);
    $resolver = app(IconSetResolverContract::class);

    expect($resolver->resolve('brand')->source)->toBe('path');
})->with(['another prefix' => 'other', 'a prefix with a colon' => 'brand:x']);

it('throws when the only source answers with a different prefix', function () {
    useIconSources([['source' => MislabelledIconSetSource::class, 'returns' => 'other']]);

    expect(fn () => app(IconSetResolverContract::class)->resolve('brand'))->toThrow(IconSetNotFoundException::class);
});
