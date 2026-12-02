<?php

declare(strict_types=1);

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

    expect(resolve(IconSetInfoFinder::class)->find('brand'))->toBe([
        'name' => 'Test Set',
        'total' => 12,
        'prefix' => 'brand',
    ]);
});

it('reads the info key of a combined set', function () {
    $root = temporaryDirectory();
    file_put_contents($root.'/brand.json', json_encode([
        'prefix' => 'brand',
        'info' => [
            'name' => 'Brand',
            'total' => 100,
        ],
        'icons' => ['star' => ['body' => '<path/>']],
    ], JSON_THROW_ON_ERROR));
    useIconSources([['source' => 'path', 'path' => $root]]);

    expect(resolve(IconSetInfoFinder::class)->find('brand'))->toBe([
        'name' => 'Brand',
        'total' => 100,
        'prefix' => 'brand',
    ]);
});

it('keeps the prefix a set names itself', function () {
    $root = temporaryDirectory();
    writeSplitSet($root, 'brand');
    file_put_contents($root.'/brand/info.json', '{"prefix":"brand","name":"Brand"}');
    useIconSources([['source' => 'path', 'path' => $root]]);

    expect(resolve(IconSetInfoFinder::class)->find('brand'))->toBe(['prefix' => 'brand', 'name' => 'Brand']);
});

it('reports only the prefix of a set that holds no info', function (Closure $write) {
    $root = temporaryDirectory();
    $write($root);
    useIconSources([['source' => 'path', 'path' => $root]]);

    expect(resolve(IconSetInfoFinder::class)->find('brand'))->toBe(['prefix' => 'brand']);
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
]);

it('throws for a set no source holds', function () {
    useIconSources([['source' => 'path', 'path' => temporaryDirectory()]]);

    expect(fn () => resolve(IconSetInfoFinder::class)->find('brand'))
        ->toThrow(IconSetNotFoundException::class, 'Could not find the icons file for the set: brand');
});
