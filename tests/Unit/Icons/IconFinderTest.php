<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\Data\FoundIcons;
use AbeTwoThree\LaravelIconifyApi\Data\IconEntry;
use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconFinder as IconFinderContract;
use AbeTwoThree\LaravelIconifyApi\Icons\IconFinder;

/**
 * Builds an IconFinder over a combined `test.json` set, read through a real path source.
 *
 * @param  array<string, mixed>|string  $set  The set's data, or its raw JSON.
 */
function finderOverSet(array|string $set): IconFinder
{
    $root = temporaryDirectory();
    file_put_contents($root.'/test.json', is_string($set) ? $set : json_encode($set, JSON_THROW_ON_ERROR));
    useIconSources([['source' => 'path', 'path' => $root]]);

    return resolve(IconFinder::class);
}

it('can find multiple icons', function (
    string $set,
    array $requested
) {
    $iconFinder = resolve(IconFinder::class);
    $icons = $iconFinder->find($set, $requested);

    expect($icons)->toBeInstanceOf(FoundIcons::class)
        ->and($icons)->toHaveCount(count(array_unique($requested)));

    foreach ($icons as $entry) {
        expect($entry)->toBeInstanceOf(IconEntry::class)
            ->and($entry->isFound())->toBeTrue();
    }
})->with([
    ['mdi', ['home', 'account']],
    ['mdi', ['home', 'account', 'abacus']],
    ['mdi', ['account-cash']],
    ['heroicons', ['academic-cap', 'adjustments-vertical']],
    ['heroicons', ['academic-cap', 'adjustments-vertical', 'chart-pie-16-solid']],
    ['heroicons', ['swatch', 'code-solid']],
]);

it('can find a specific icon', function (
    string $set,
    array $icon,
) {
    $iconFinder = resolve(IconFinder::class);
    $icons = $iconFinder->find($set, $icon);

    expect($icons)->toBeInstanceOf(FoundIcons::class);

    foreach ($icon as $name) {
        expect($icons->get($name))->toBeInstanceOf(IconEntry::class)
            ->and($icons->get($name)?->icons)->not->toBeEmpty();
    }
})->with([
    ['mdi', ['home']],
    ['heroicons', ['academic-cap']],
]);

it('returns proper response but fails to find icon', function (
    string $set,
    array $icon,
) {
    $iconFinder = resolve(IconFinder::class);
    $icons = $iconFinder->find($set, $icon);

    expect($icons)->toBeInstanceOf(FoundIcons::class);

    foreach ($icon as $name) {
        $entry = $icons->get($name);

        expect($entry)->toBeInstanceOf(IconEntry::class)
            ->and($entry?->icons)->toBe([])
            ->and($entry?->notFound)->toBe(['not-an-icon']);
    }
})->with([
    ['mdi', ['not-an-icon']],
    ['heroicons', ['not-an-icon']],
]);

it('marks alias as not found when alias parent icon is missing', function () {
    $finder = finderOverSet([
        'prefix' => 'test',
        'lastModified' => time(),
        'icons' => [],
        'aliases' => [
            'broken-alias' => [
                'parent' => 'missing-parent',
            ],
        ],
    ]);

    $result = $finder->find('test', ['broken-alias']);

    expect($result->get('broken-alias'))->not->toBeNull();
    expect($result->get('broken-alias')?->aliases)->toHaveKey('broken-alias');
    expect($result->get('broken-alias')?->icons)->toBe([]);
    expect($result->get('broken-alias')?->notFound)->toBe(['broken-alias']);
});

it('resolves multi-level alias chains to parent icon', function () {
    $finder = finderOverSet([
        'prefix' => 'test',
        'lastModified' => time(),
        'icons' => [
            'base' => [
                'body' => '<path d="M0 0"/>',
                'width' => 24,
                'height' => 24,
            ],
        ],
        'aliases' => [
            'second' => [
                'parent' => 'base',
                'rotate' => 1,
            ],
            'first' => [
                'parent' => 'second',
                'hFlip' => true,
            ],
        ],
    ]);

    $result = $finder->find('test', ['first']);

    expect($result->get('first'))->not->toBeNull();
    expect($result->get('first')?->icons)->toHaveKey('base');
    expect($result->get('first')?->aliases)->toHaveKeys(['first', 'second']);
    expect($result->get('first')?->notFound)->toBe([]);
});

it('marks alias chain cycles as not found', function () {
    $finder = finderOverSet([
        'prefix' => 'test',
        'lastModified' => time(),
        'icons' => [],
        'aliases' => [
            'a' => ['parent' => 'b'],
            'b' => ['parent' => 'a'],
        ],
    ]);

    $result = $finder->find('test', ['a']);

    expect($result->get('a'))->not->toBeNull();
    expect($result->get('a')?->icons)->toBe([]);
    expect($result->get('a')?->aliases)->toHaveKeys(['a', 'b']);
    expect($result->get('a')?->notFound)->toBe(['a']);
});

it('carries icon set root defaults on every returned icon', function () {
    $iconFinder = resolve(IconFinder::class);
    $result = $iconFinder->find('heroicons', ['clock']);

    expect($result->get('clock')?->defaults)->toBe(['width' => 24, 'height' => 24]);
});

it('carries every legal icon set root default', function () {
    $finder = finderOverSet([
        'prefix' => 'test',
        'lastModified' => time(),
        'left' => 1,
        'top' => 2,
        'width' => 32,
        'height' => 48,
        'rotate' => 1,
        'hFlip' => true,
        'vFlip' => false,
        'icons' => ['base' => ['body' => '<path d="M0 0"/>']],
        'aliases' => [],
    ]);

    $result = $finder->find('test', ['base']);

    expect($result->get('base')?->defaults)->toBe([
        'left' => 1,
        'top' => 2,
        'width' => 32,
        'height' => 48,
        'rotate' => 1,
        'hFlip' => true,
        'vFlip' => false,
    ]);
});

it('returns icon set root defaults verbatim, whatever type the file used', function () {
    // Nothing between json_decode() and the renderer coerces these, so the published
    // TIconDefaults shape has to admit them. See the note on TIconSetData.
    $finder = finderOverSet('{"prefix":"test","lastModified":1,"left":"-2","width":"24",'
        .'"height":24,"rotate":"1","hFlip":1,"icons":{"base":{"body":"<path d=\"M0 0\"/>"}},"aliases":{}}');

    $result = $finder->find('test', ['base']);

    expect($result->get('base')?->defaults)->toBe([
        'left' => '-2',
        'width' => '24',
        'height' => 24,
        'rotate' => '1',
        'hFlip' => 1,
    ]);
});

it('emits an empty defaults array when the icon set root has none', function () {
    $finder = finderOverSet([
        'prefix' => 'test',
        'lastModified' => time(),
        'icons' => ['base' => ['body' => '<path d="M0 0"/>']],
        'aliases' => [],
    ]);

    $result = $finder->find('test', ['base']);

    expect($result->get('base')?->defaults)->toBe([]);
});

/**
 * Builds an IconFinder over a temp set with a safe and an unsafe icon, each aliased.
 */
function finderOverUnsafeSet(): IconFinder
{
    return finderOverSet([
        'prefix' => 'test',
        'lastModified' => 1,
        'icons' => [
            'safe' => ['body' => '<path d="M0 0h24v24H0z"/>'],
            'unsafe' => ['body' => '<path onload="alert(1)" d="M0 0h24v24H0z"/>'],
        ],
        'aliases' => [
            'safe-alias' => ['parent' => 'safe'],
            'unsafe-alias' => ['parent' => 'unsafe'],
        ],
    ]);
}

it('returns an unsafe body unchanged while reject_unsafe_bodies is off', function () {
    $finder = finderOverUnsafeSet();

    $result = $finder->find('test', ['unsafe']);

    expect($result->get('unsafe')?->icons)->toHaveKey('unsafe')
        ->and($result->get('unsafe')?->notFound)->toBe([]);
});

it('reports an unsafe icon as not found when reject_unsafe_bodies is on', function () {
    config()->set('iconify-api.reject_unsafe_bodies', true);
    $finder = finderOverUnsafeSet();

    expect($finder->find('test', ['unsafe'])->get('unsafe')?->toArray())->toBe([
        'icons' => [],
        'aliases' => [],
        'defaults' => [],
        'not_found' => ['unsafe'],
    ]);
});

it('reports an alias of an unsafe icon as not found', function () {
    config()->set('iconify-api.reject_unsafe_bodies', true);
    $finder = finderOverUnsafeSet();

    expect($finder->find('test', ['unsafe-alias'])->get('unsafe-alias')?->toArray())->toBe([
        'icons' => [],
        'aliases' => [],
        'defaults' => [],
        'not_found' => ['unsafe-alias'],
    ]);
});

it('keeps safe icons and their aliases when reject_unsafe_bodies is on', function () {
    config()->set('iconify-api.reject_unsafe_bodies', true);
    $finder = finderOverUnsafeSet();

    $result = $finder->find('test', ['safe', 'safe-alias']);

    expect($result->get('safe')?->icons)->toHaveKey('safe')
        ->and($result->get('safe-alias')?->icons)->toHaveKey('safe')
        ->and($result->get('safe')?->notFound)->toBe([])
        ->and($result->get('safe-alias')?->notFound)->toBe([]);
});

it('logs a warning naming each skipped icon', function () {
    config()->set('iconify-api.reject_unsafe_bodies', true);
    $logs = capturePackageLogs();
    $finder = finderOverUnsafeSet();

    $finder->find('test', ['unsafe', 'safe']);

    expect(loggedLines($logs))->toBe([
        ['warning', 'Skipped an icon whose body failed IconBody::isSafe().', ['prefix' => 'test', 'icon' => 'unsafe']],
    ]);
});

it('logs nothing for a skipped icon while log_channel is null', function () {
    config()->set('iconify-api.reject_unsafe_bodies', true);
    $lines = listenForAnyLogLine();
    $finder = finderOverUnsafeSet();

    $result = $finder->find('test', ['unsafe', 'safe']);

    expect($result->get('unsafe')?->notFound)->toBe(['unsafe'])
        ->and($lines)->toHaveCount(0);
});

it('logs a skipped icon once a day, even after its cached miss expires', function () {
    config()->set('iconify-api.reject_unsafe_bodies', true);
    $logs = capturePackageLogs();
    finderOverUnsafeSet();

    app(IconFinderContract::class)->find('test', ['unsafe']);
    $this->travel(301)->seconds();
    app()->forgetScopedInstances();
    app(IconFinderContract::class)->find('test', ['unsafe']);

    expect(loggedLines($logs))->toHaveCount(1);

    $this->travel(86400)->seconds();
    app()->forgetScopedInstances();
    app(IconFinderContract::class)->find('test', ['unsafe']);

    expect(loggedLines($logs))->toHaveCount(2);
});

/**
 * Builds an IconFinder over a temp set holding one icon with the given raw definition.
 *
 * @param  array<string, mixed>  $icon
 */
function finderOverMalformedIcon(array $icon): IconFinder
{
    return finderOverSet([
        'prefix' => 'test',
        'lastModified' => 1,
        'icons' => ['broken' => $icon],
        'aliases' => [],
    ]);
}

it('reports an icon with a non-string body as not found', function () {
    config()->set('iconify-api.reject_unsafe_bodies', true);
    $finder = finderOverMalformedIcon(['body' => 5]);

    expect($finder->find('test', ['broken'])->get('broken')?->toArray())->toBe([
        'icons' => [],
        'aliases' => [],
        'defaults' => [],
        'not_found' => ['broken'],
    ]);
});

it('reports an icon with no body as not found', function () {
    config()->set('iconify-api.reject_unsafe_bodies', true);
    $finder = finderOverMalformedIcon(['width' => 24]);

    expect($finder->find('test', ['broken'])->get('broken')?->toArray())->toBe([
        'icons' => [],
        'aliases' => [],
        'defaults' => [],
        'not_found' => ['broken'],
    ]);
});

it('finds icons and aliases in icon set data held in memory', function () {
    $data = ['prefix' => 'x', 'width' => 20, 'height' => 20,
        'icons' => ['a' => ['body' => '<path d="M0 0"/>']],
        'aliases' => ['b' => ['parent' => 'a', 'hFlip' => true], 'loop' => ['parent' => 'loop']]];

    $found = app(IconFinder::class)->findInData('x', $data, ['a', 'b', 'loop', 'nope']);

    expect($found)->toBeInstanceOf(FoundIcons::class)
        ->and($found->get('a')?->icons)->toHaveKey('a')
        ->and($found->get('a')?->defaults)->toBe(['width' => 20, 'height' => 20])
        ->and($found->get('b')?->aliases)->toHaveKey('b')
        ->and($found->get('b')?->icons)->toHaveKey('a')
        ->and($found->get('loop')?->notFound)->toBe(['loop'])
        ->and($found->get('nope')?->notFound)->toBe(['nope']);
});
