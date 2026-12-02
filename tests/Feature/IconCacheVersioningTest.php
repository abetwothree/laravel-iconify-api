<?php

declare(strict_types=1);

beforeEach(function () {
    config()->set('cache.default', 'array');
    config()->set('iconify-api.cache_store', 'array');
});

it('serves a redrawn icon after an npm update without clearing the cache', function () {
    $root = temporaryDirectory();
    writeBrandSet($root, 'M1', '1.0.0');
    useIconSources([['source' => 'npm-icon-sets', 'path' => $root]]);

    expect(icon('brand:star'))->toContain('M1');

    writeBrandSet($root, 'M2', '1.0.1');
    app()->forgetScopedInstances();

    expect(icon('brand:star'))->toContain('M2');

    $starKeys = array_filter(cachedKeys(), static fn (string $key): bool => str_ends_with($key, ':icon:2:star'));

    expect($starKeys)->toHaveCount(2)
        ->and(array_unique($starKeys))->toHaveCount(2);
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
