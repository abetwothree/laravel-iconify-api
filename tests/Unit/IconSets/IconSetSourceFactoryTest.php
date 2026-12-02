<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetResolver as IconSetResolverContract;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetSourceFactory;
use AbeTwoThree\LaravelIconifyApi\IconSets\Sources\ComposerCollectionSource;
use AbeTwoThree\LaravelIconifyApi\IconSets\Sources\ComposerIconSetsSource;
use AbeTwoThree\LaravelIconifyApi\IconSets\Sources\NpmCollectionSource;
use AbeTwoThree\LaravelIconifyApi\IconSets\Sources\NpmIconSetsSource;
use AbeTwoThree\LaravelIconifyApi\IconSets\Sources\PathSource;
use AbeTwoThree\LaravelIconifyApi\Tests\Fixtures\Sources\FixedIconSetSource;

it('builds the configured sources in order', function () {
    $classes = array_map(fn (object $source) => $source::class, app(IconSetSourceFactory::class)->make());

    expect($classes)->toBe([
        NpmIconSetsSource::class,
        NpmCollectionSource::class,
        ComposerIconSetsSource::class,
        ComposerCollectionSource::class,
    ]);
});

it('builds a path source and a custom source class with its config entry', function () {
    $entry = ['source' => FixedIconSetSource::class, 'prefixes' => ['x']];
    useIconSources([['source' => 'path', 'path' => temporaryDirectory()], $entry]);

    [$path, $custom] = app(IconSetSourceFactory::class)->make();

    expect($path)->toBeInstanceOf(PathSource::class)
        ->and($custom)->toBeInstanceOf(FixedIconSetSource::class)
        ->and($custom->options)->toBe($entry);
});

it('lets a v1 icons_location replace the npm source paths', function () {
    $root = temporaryDirectory();
    writeSplitSet($root.'/@iconify-json', 'brand');
    config()->set('iconify-api.icons_location', $root);
    app()->forgetScopedInstances();

    expect(app(IconSetResolverContract::class)->resolve('brand')->source)->toBe('npm-icon-sets');
});

it('ignores an empty or null icons_location', function (mixed $legacy) {
    $root = temporaryDirectory();
    writeSplitSet($root.'/@iconify-json', 'brand');
    useIconSources([['source' => 'npm-icon-sets', 'path' => $root]]);
    config()->set('iconify-api.icons_location', $legacy);

    expect(app(IconSetResolverContract::class)->resolve('brand')->source)->toBe('npm-icon-sets');
})->with(['empty string' => [''], 'null' => [null]]);

it('rejects an entry it cannot build', function (mixed $entry, string $message) {
    config()->set('iconify-api.sources', [$entry]);

    expect(fn () => app(IconSetSourceFactory::class)->make())->toThrow(InvalidArgumentException::class, $message);
})->with([
    'unknown name' => [['source' => 'nope'], 'iconify-api.sources.0 is not a valid icon set source.'],
    'not a source class' => [['source' => stdClass::class], 'iconify-api.sources.0 is not a valid icon set source.'],
    'not an array' => ['npm-icon-sets', 'iconify-api.sources.0 is not a valid icon set source.'],
    'missing path' => [['source' => 'npm-icon-sets'], 'iconify-api.sources.0 (npm-icon-sets) needs a path.'],
    'empty path' => [['source' => 'path', 'path' => ''], 'iconify-api.sources.0 (path) needs a path.'],
]);

it('surfaces a bad config on the first resolve, not at construction', function () {
    useIconSources([['source' => 'nope']]);
    $resolver = app(IconSetResolverContract::class);

    expect(fn () => $resolver->resolve('mdi'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $resolver->prefixes())->toThrow(InvalidArgumentException::class);
});
