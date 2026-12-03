<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetLayout;
use AbeTwoThree\LaravelIconifyApi\IconSets\Sources\ComposerCollectionSource;
use AbeTwoThree\LaravelIconifyApi\Tests\Fixtures\Composer\FakeInstalledPackages;

/**
 * Builds a source whose `iconify/json` package lives at the given path.
 */
function collectionSourceAt(string $path): ComposerCollectionSource
{
    return new ComposerCollectionSource(new FakeInstalledPackages([
        'iconify/json' => ['path' => $path, 'version' => '2.2.565@abc', 'type' => 'library'],
    ]));
}

it('finds a set in the composer collection', function () {
    $set = collectionSourceAt(nodeModulesPath().'/@iconify/json')->find('lucide');

    expect($set)->not->toBeNull()
        ->and($set->layout)->toBe(IconSetLayout::Combined)
        ->and($set->iconsFile)->toBe($set->infoFile)
        ->and(normalisePath($set->iconsFile))->toEndWith('/json/lucide.json')
        ->and($set->source)->toBe('composer-collection')
        ->and($set->version)->toBe('2.2.565@abc');
});

it('returns null for a prefix the collection lacks', fn () => expect(collectionSourceAt(nodeModulesPath().'/@iconify/json')->find('not-a-set'))->toBeNull());

it('lists the json files in the collection', fn () => expect(collectionSourceAt(nodeModulesPath().'/@iconify/json')->prefixes())->toContain('lucide'));

it('finds nothing when iconify/json is not installed', function () {
    $source = new ComposerCollectionSource(new FakeInstalledPackages([]));

    expect($source->find('lucide'))->toBeNull()
        ->and($source->prefixes())->toBe([]);
});

it('does not build a path from an unsafe prefix', function () {
    $root = temporaryDirectory();
    mkdir($root.'/json', 0777, true);
    file_put_contents($root.'/secret.json', '{}');

    expect(collectionSourceAt($root)->find('../secret'))->toBeNull();
});
