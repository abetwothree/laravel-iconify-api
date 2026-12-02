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

    expect($before)->toBe('mtime:1700000000@'.$root.'/legacy.json')
        ->and($source->find('legacy')?->version)->toBe('mtime:1700000100@'.$root.'/legacy.json');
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

    expect($before)->toBe('mtime:1700000000-1700000000@'.$root.'/brand/icons.json')
        ->and($source->find('brand')?->version)->toBe('mtime:1700000000-1700000100@'.$root.'/brand/icons.json');
});

it('versions a split set by its icons file when it has no info file', function () {
    $root = temporaryDirectory();
    writeSplitSet($root, 'brand');
    unlink($root.'/brand/info.json');
    touch($root.'/brand/icons.json', 1700000000);

    expect((new PathSource($root))->find('brand')?->version)->toBe('mtime:1700000000-0@'.$root.'/brand/icons.json');
});

it('changes a split set version when its info file is edited to a time still older than its icons file', function () {
    $root = temporaryDirectory();
    writeSplitSet($root, 'brand');
    touch($root.'/brand/icons.json', 1700000200);
    touch($root.'/brand/info.json', 1700000000);
    $source = new PathSource($root);
    $before = $source->find('brand')?->version;

    touch($root.'/brand/info.json', 1700000100);
    clearstatcache();

    expect($source->find('brand')?->version)->not->toBe($before);
});

it('keeps two folders that serve one prefix on separate cache tokens', function () {
    $first = temporaryDirectory();
    $second = temporaryDirectory();

    foreach ([$first, $second] as $root) {
        writeSplitSet($root, 'brand');
        touch($root.'/brand/icons.json', 1700000000);
        touch($root.'/brand/info.json', 1700000000);
    }

    expect((new PathSource($first))->find('brand')?->cacheToken())
        ->not->toBe((new PathSource($second))->find('brand')?->cacheToken());
});

it('keeps a split folder and a combined file that serve one prefix on separate cache tokens', function () {
    $root = temporaryDirectory();
    writeSplitSet($root, 'brand');
    writeCombinedSet($root, 'brand');
    touch($root.'/brand/icons.json', 1700000000);
    touch($root.'/brand/info.json', 1700000000);
    touch($root.'/brand.json', 1700000000);
    $source = new PathSource($root);
    $split = $source->find('brand');

    unlink($root.'/brand/icons.json');
    unlink($root.'/brand/info.json');
    rmdir($root.'/brand');
    clearstatcache();
    $combined = $source->find('brand');

    expect($split?->layout)->toBe(IconSetLayout::Split)
        ->and($combined?->layout)->toBe(IconSetLayout::Combined)
        ->and($combined?->cacheToken())->not->toBe($split?->cacheToken());
});

it('lists sets whose names start with a dot', function () {
    $root = temporaryDirectory();
    writeSplitSet($root, '.brand');
    writeCombinedSet($root, '.legacy');
    writeSplitSet($root, 'plain');
    $source = new PathSource($root);

    expect($source->prefixes())->toBe(['.brand', '.legacy', 'plain'])
        ->and($source->find('.brand')?->prefix)->toBe('.brand')
        ->and($source->find('.legacy')?->prefix)->toBe('.legacy');
});
