<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetLayout;
use AbeTwoThree\LaravelIconifyApi\IconSets\Sources\NpmCollectionSource;

it('finds a set in the full npm collection', function () {
    $set = (new NpmCollectionSource(nodeModulesPath()))->find('lucide');
    $package = json_decode((string) file_get_contents(nodeModulesPath().'/@iconify/json/package.json'), true);

    expect($set)->not->toBeNull()
        ->and($set->layout)->toBe(IconSetLayout::Combined)
        ->and($set->iconsFile)->toBe($set->infoFile)
        ->and(normalisePath($set->iconsFile))->toEndWith('/@iconify/json/json/lucide.json')
        ->and($set->source)->toBe('npm-collection')
        ->and($set->version)->toBe($package['version']);
});

it('returns null for a prefix the collection lacks', fn () => expect((new NpmCollectionSource(nodeModulesPath()))->find('not-a-set'))->toBeNull());

it('does not build a path from an unsafe prefix', function () {
    $root = temporaryDirectory();
    mkdir($root.'/@iconify/json/json', 0777, true);
    file_put_contents($root.'/@iconify/json/json/../secret.json', '{}');

    expect((new NpmCollectionSource($root))->find('../secret'))->toBeNull();
});

it('versions a set by its file modified time when package.json is missing', function () {
    $root = temporaryDirectory();
    mkdir($root.'/@iconify/json/json', 0777, true);
    touch($root.'/@iconify/json/json/custom.json', 1700000000);

    expect((new NpmCollectionSource($root))->find('custom')?->version)->toBe('mtime:1700000000');
});

it('lists the json files in the collection', fn () => expect((new NpmCollectionSource(nodeModulesPath()))->prefixes())->toContain('lucide', 'mdi', 'heroicons'));

it('lists the json files sorted and nothing when the folder is missing', function () {
    $root = temporaryDirectory();
    mkdir($root.'/@iconify/json/json', 0777, true);
    file_put_contents($root.'/@iconify/json/json/zeta.json', '{}');
    file_put_contents($root.'/@iconify/json/json/alpha.json', '{}');
    file_put_contents($root.'/@iconify/json/json/notes.txt', '');

    expect((new NpmCollectionSource($root))->prefixes())->toBe(['alpha', 'zeta'])
        ->and((new NpmCollectionSource(temporaryDirectory()))->prefixes())->toBe([]);
});

it('reads the collection version once per source instance', function () {
    $root = temporaryDirectory();
    mkdir($root.'/@iconify/json/json', 0777, true);
    writeCombinedSet($root.'/@iconify/json/json', 'custom');
    file_put_contents($root.'/@iconify/json/package.json', '{"version":"1.0.0"}');
    $source = new NpmCollectionSource($root);

    expect($source->find('custom')?->version)->toBe('1.0.0');

    file_put_contents($root.'/@iconify/json/package.json', '{"version":"2.0.0"}');

    expect($source->find('custom')?->version)->toBe('1.0.0')
        ->and((new NpmCollectionSource($root))->find('custom')?->version)->toBe('2.0.0');
});
