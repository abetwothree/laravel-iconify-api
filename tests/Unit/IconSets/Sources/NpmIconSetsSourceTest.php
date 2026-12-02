<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetLayout;
use AbeTwoThree\LaravelIconifyApi\IconSets\Sources\NpmIconSetsSource;

it('finds a set installed as its own npm package', function () {
    $set = (new NpmIconSetsSource(nodeModulesPath()))->find('mdi');
    $package = json_decode((string) file_get_contents(nodeModulesPath().'/@iconify-json/mdi/package.json'), true);

    expect($set)->not->toBeNull()
        ->and($set->layout)->toBe(IconSetLayout::Split)
        ->and(normalisePath($set->iconsFile))->toEndWith('/@iconify-json/mdi/icons.json')
        ->and(normalisePath($set->infoFile))->toEndWith('/@iconify-json/mdi/info.json')
        ->and($set->source)->toBe('npm-icon-sets')
        ->and($set->version)->toBe($package['version']);
});

it('does not find a set only the full collection has', fn () => expect((new NpmIconSetsSource(nodeModulesPath()))->find('lucide'))->toBeNull());

it('does not build a path from an unsafe prefix', function () {
    $root = temporaryDirectory();
    mkdir($root.'/@iconify-json/a', 0777, true);
    file_put_contents($root.'/@iconify-json/a/icons.json', '{}');
    file_put_contents($root.'/x.json', '{}');

    expect((new NpmIconSetsSource($root.'/@iconify-json/a'))->find('../x'))->toBeNull()
        ->and((new NpmIconSetsSource($root))->find('../x'))->toBeNull()
        ->and((new NpmIconSetsSource($root))->find(''))->toBeNull();
});

it('versions a set without package.json by its icons file modified time', function () {
    $root = temporaryDirectory();
    mkdir($root.'/@iconify-json/custom', 0777, true);
    touch($root.'/@iconify-json/custom/icons.json', 1700000000);

    expect((new NpmIconSetsSource($root))->find('custom')?->version)->toBe('mtime:1700000000');
});

it('versions a set with an unusable package.json by its icons file modified time', function (string $contents) {
    $root = temporaryDirectory();
    mkdir($root.'/@iconify-json/custom', 0777, true);
    touch($root.'/@iconify-json/custom/icons.json', 1700000000);
    file_put_contents($root.'/@iconify-json/custom/package.json', $contents);

    expect((new NpmIconSetsSource($root))->find('custom')?->version)->toBe('mtime:1700000000');
})->with([
    'invalid json' => '{not json',
    'no version' => '{"name":"x"}',
    'empty version' => '{"version":""}',
    'non-string version' => '{"version":2}',
]);

it('lists only folders that hold an icons file', function () {
    $root = temporaryDirectory();
    mkdir($root.'/@iconify-json/brand', 0777, true);
    mkdir($root.'/@iconify-json/empty', 0777, true);
    file_put_contents($root.'/@iconify-json/brand/icons.json', '{}');

    expect((new NpmIconSetsSource($root))->prefixes())->toBe(['brand']);
});

it('lists nothing when the folder is missing', fn () => expect((new NpmIconSetsSource(temporaryDirectory()))->prefixes())->toBe([]));
