<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetLayout;
use AbeTwoThree\LaravelIconifyApi\IconSets\Sources\PathSource;

it('finds a split set in a folder', function () {
    $root = temporaryDirectory();
    writeSplitSet($root, 'brand');
    $set = (new PathSource($root))->find('brand');

    expect($set)->not->toBeNull()
        ->and($set->prefix)->toBe('brand')
        ->and($set->layout)->toBe(IconSetLayout::Split)
        ->and(normalisePath($set->iconsFile))->toEndWith('/brand/icons.json')
        ->and(normalisePath($set->infoFile))->toEndWith('/brand/info.json')
        ->and($set->source)->toBe('path');
});

it('finds a combined set file in a folder', function () {
    $root = temporaryDirectory();
    file_put_contents($root.'/legacy.json', '{}');
    $set = (new PathSource($root))->find('legacy');

    expect($set)->not->toBeNull()
        ->and($set->layout)->toBe(IconSetLayout::Combined)
        ->and(normalisePath($set->iconsFile))->toEndWith('/legacy.json')
        ->and($set->infoFile)->toBe($set->iconsFile);
});

it('prefers the split layout when both exist', function () {
    $root = temporaryDirectory();
    writeSplitSet($root, 'both');
    file_put_contents($root.'/both.json', '{}');

    expect((new PathSource($root))->find('both')?->layout)->toBe(IconSetLayout::Split);
});

it('returns null for a missing set and for an unsafe prefix', function () {
    $root = temporaryDirectory();
    mkdir($root.'/sets', 0777, true);
    writeSplitSet($root, 'x');
    file_put_contents($root.'/x.json', '{}');

    expect((new PathSource($root.'/sets'))->find('absent'))->toBeNull()
        ->and((new PathSource($root.'/sets'))->find('../x'))->toBeNull()
        ->and((new PathSource($root.'/sets'))->find('.'))->toBeNull();
});

it('changes the version when the file is edited', function () {
    $root = temporaryDirectory();
    file_put_contents($root.'/legacy.json', '{}');
    $source = new PathSource($root);

    touch($root.'/legacy.json', 1700000000);
    $before = $source->find('legacy')?->version;
    touch($root.'/legacy.json', 1700000100);
    clearstatcache();

    expect($before)->toBe('mtime:1700000000')
        ->and($source->find('legacy')?->version)->toBe('mtime:1700000100');
});

it('lists split and combined sets once each', function () {
    $root = temporaryDirectory();
    writeSplitSet($root, 'brand');
    writeSplitSet($root, 'both');
    mkdir($root.'/empty', 0777, true);
    file_put_contents($root.'/both.json', '{}');
    file_put_contents($root.'/legacy.json', '{}');

    expect((new PathSource($root))->prefixes())->toBe(['both', 'brand', 'legacy'])
        ->and((new PathSource($root.'/missing'))->prefixes())->toBe([]);
});

it('leaves out folders whose names find() would reject', function () {
    $root = temporaryDirectory();
    writeSplitSet($root, 'good');
    writeSplitSet($root, 'x..y');

    if (DIRECTORY_SEPARATOR === '/') {
        writeSplitSet($root, 'a:b');
    }

    expect((new PathSource($root))->prefixes())->toBe(['good'])
        ->and((new PathSource($root))->find('x..y'))->toBeNull();
});

it('changes a split set version when only its info file is edited', function () {
    $root = temporaryDirectory();
    writeSplitSet($root, 'brand');
    touch($root.'/brand/icons.json', 1700000000);
    touch($root.'/brand/info.json', 1700000000);
    $source = new PathSource($root);
    $before = $source->find('brand')?->version;

    touch($root.'/brand/info.json', 1700000100);
    clearstatcache();

    expect($before)->toBe('mtime:1700000000')
        ->and($source->find('brand')?->version)->toBe('mtime:1700000100');
});

it('versions a split set by its icons file when it has no info file', function () {
    $root = temporaryDirectory();
    writeSplitSet($root, 'brand');
    unlink($root.'/brand/info.json');
    touch($root.'/brand/icons.json', 1700000000);

    expect((new PathSource($root))->find('brand')?->version)->toBe('mtime:1700000000');
});
