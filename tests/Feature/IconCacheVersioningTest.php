<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

beforeEach(function () {
    config()->set('cache.default', 'array');
    config()->set('iconify-api.cache_store', 'array');
});

/**
 * Writes `@iconify-json/brand` with one `star` icon whose body is the given path data.
 */
function writeBrandSet(string $root, string $pathData, string $version): void
{
    $directory = $root.'/@iconify-json/brand';
    File::ensureDirectoryExists($directory);
    file_put_contents($directory.'/icons.json', json_encode([
        'prefix' => 'brand',
        'lastModified' => 1,
        'icons' => ['star' => ['body' => '<path d="'.$pathData.'"/>']],
        'aliases' => [],
        'width' => 24,
        'height' => 24,
    ], JSON_THROW_ON_ERROR));
    file_put_contents($directory.'/info.json', '{}');
    file_put_contents($directory.'/package.json', json_encode(['version' => $version], JSON_THROW_ON_ERROR));
}

it('serves a redrawn icon after an npm update without clearing the cache', function () {
    $root = temporaryDirectory();
    writeBrandSet($root, 'M1', '1.0.0');
    useIconSources([['source' => 'npm-icon-sets', 'path' => $root]]);

    expect(icon('brand:star'))->toContain('M1');

    writeBrandSet($root, 'M2', '1.0.1');
    app()->forgetScopedInstances();

    expect(icon('brand:star'))->toContain('M2');
});

it('keeps separate entries when a set moves from npm to composer', function () {
    useIconSources([['source' => 'npm-icon-sets', 'path' => nodeModulesPath()]]);
    expect(icon('heroicons:clock'))->toContain('<svg');

    useIconSources([['source' => 'composer-icon-sets']]);
    expect(icon('heroicons:clock'))->toContain('<svg');

    $clockKeys = array_values(array_filter(cachedKeys(), static fn (string $key): bool => str_ends_with($key, ':icon:2:clock')));

    expect($clockKeys)->toHaveCount(2)
        ->and(array_unique($clockKeys))->toHaveCount(2);
});
