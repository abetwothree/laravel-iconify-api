<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconSetInfoFinder as IconSetInfoFinderContract;
use AbeTwoThree\LaravelIconifyApi\Icons\IconSetInfoFinder;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetNotFoundException;

it('reads the whole info.json of a split set and adds the missing prefix', function () {
    $root = temporaryDirectory();
    writeSplitSet($root, 'brand');
    file_put_contents($root.'/brand/info.json', json_encode([
        'name' => 'Test Set',
        'total' => 12,
    ], JSON_THROW_ON_ERROR));
    useIconSources([['source' => 'path', 'path' => $root]]);

    expect(resolve(IconSetInfoFinder::class)->find('brand')->toArray())->toBe([
        'name' => 'Test Set',
        'total' => 12,
        'prefix' => 'brand',
    ]);
});

it('reads the top-level info key of a combined set', function (array $set) {
    $root = temporaryDirectory();
    file_put_contents($root.'/brand.json', json_encode($set, JSON_THROW_ON_ERROR));
    useIconSources([['source' => 'path', 'path' => $root]]);

    expect(resolve(IconSetInfoFinder::class)->find('brand')->toArray())->toBe([
        'name' => 'Brand',
        'total' => 100,
        'prefix' => 'brand',
    ]);
})->with([
    'info key before the icons' => [[
        'prefix' => 'brand',
        'info' => ['name' => 'Brand', 'total' => 100],
        'icons' => ['star' => ['body' => '<path/>']],
    ]],
    'icon named info before the info key' => [[
        'prefix' => 'brand',
        'icons' => ['info' => ['body' => '<path/>']],
        'info' => ['name' => 'Brand', 'total' => 100],
    ]],
]);

it('keeps the prefix a set names itself', function () {
    $root = temporaryDirectory();
    writeSplitSet($root, 'brand');
    file_put_contents($root.'/brand/info.json', '{"prefix":"brand","name":"Brand"}');
    useIconSources([['source' => 'path', 'path' => $root]]);

    expect(resolve(IconSetInfoFinder::class)->find('brand')->toArray())->toBe(['prefix' => 'brand', 'name' => 'Brand']);
});

it('reports only the prefix of a set that holds no info', function (Closure $write) {
    $root = temporaryDirectory();
    $write($root);
    useIconSources([['source' => 'path', 'path' => $root]]);

    expect(resolve(IconSetInfoFinder::class)->find('brand')->toArray())->toBe(['prefix' => 'brand']);
})->with([
    'split set without info.json' => function (string $root): void {
        writeSplitSet($root, 'brand');
        unlink($root.'/brand/info.json');
    },
    'combined set without an info key' => fn (string $root) => writeCombinedSet($root, 'brand'),
    'split set whose info.json is not an object' => function (string $root): void {
        writeSplitSet($root, 'brand');
        file_put_contents($root.'/brand/info.json', '"just a string"');
    },
    'split set whose info.json is malformed' => function (string $root): void {
        writeSplitSet($root, 'brand');
        file_put_contents($root.'/brand/info.json', '{"name":');
    },
    'combined set with an icon named info and no info key' => function (string $root): void {
        file_put_contents($root.'/brand.json', '{"prefix":"brand","icons":{"info":{"body":"<path/>"}}}');
    },
]);

it('throws for a set no source holds', function () {
    useIconSources([['source' => 'path', 'path' => temporaryDirectory()]]);

    expect(fn () => resolve(IconSetInfoFinder::class)->find('brand'))
        ->toThrow(IconSetNotFoundException::class, 'Could not find the icons file for the set: brand');
});

it('reports the requested prefix when the info names one that is not a string', function (string $json) {
    $root = temporaryDirectory();
    writeSplitSet($root, 'brand');
    file_put_contents($root.'/brand/info.json', $json);
    useIconSources([['source' => 'path', 'path' => $root]]);

    expect(resolve(IconSetInfoFinder::class)->find('brand')->prefix)->toBe('brand');
})->with([
    'a number' => '{"prefix":7,"name":"Brand"}',
    'a list' => '{"prefix":["brand"]}',
    'a boolean' => '{"prefix":true}',
]);

it('lists a set whose info is not an object, or names no string prefix, under the requested prefix', function (string $info) {
    $root = temporaryDirectory();
    writeSplitSet($root, 'odd');
    file_put_contents($root.'/odd/info.json', $info);
    useIconSources([['source' => 'path', 'path' => $root]]);

    expect(resolve(IconSetInfoFinderContract::class)->find('odd')->toArray())->toBe(['prefix' => 'odd']);
})->with(['[]', '5', '"text"', '{"prefix": 5}']);
