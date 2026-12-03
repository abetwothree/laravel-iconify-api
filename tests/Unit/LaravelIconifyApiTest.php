<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\LaravelIconifyApi;

it('covers cacheStore and domain validations', function () {
    $api = new LaravelIconifyApi;

    config()->set('iconify-api.cache_store', 'array');
    expect($api->cacheStore())->toBe('array');

    config()->set('iconify-api.cache_store', null);
    config()->set('cache.default', 'file');
    expect($api->cacheStore())->toBe('file');

    config()->set('cache.default', ['bad']);
    expect(fn () => $api->cacheStore())->toThrow(Exception::class, 'Cache store must be a string');

    config()->set('iconify-api.route_domain', null);
    expect($api->domain())->toBeNull();

    config()->set('iconify-api.route_domain', '');
    expect($api->domain())->toBeNull();

    config()->set('iconify-api.route_domain', 'example.test');
    expect($api->domain())->toBe('example.test');

    config()->set('iconify-api.route_domain', ['bad']);
    expect(fn () => $api->domain())->toThrow(Exception::class, 'Domain must be a string or null');
});

it('covers prefixes discovery and picks up a newly installed set', function () {
    $base = temporaryDirectory();

    writeSplitSet($base.'/@iconify-json', 'mdi');
    writeSplitSet($base.'/@iconify-json', 'heroicons');
    mkdir($base.'/@iconify/json/json', 0777, true);
    writeCombinedSet($base.'/@iconify/json/json', 'mdi');
    writeCombinedSet($base.'/@iconify/json/json', 'lucide');

    useIconSources([
        ['source' => 'npm-icon-sets', 'path' => $base],
        ['source' => 'npm-collection', 'path' => $base],
    ]);

    $api = new LaravelIconifyApi;

    expect($api->prefixes())->toBe(['heroicons', 'lucide', 'mdi']);

    // A memo would outlive the container reset on Octane and freeze the list at whatever
    // the first worker request saw, so a set installed later must show up — both on the
    // same instance and on a fresh one.
    writeSplitSet($base.'/@iconify-json', 'tabler');

    expect($api->prefixes())->toBe(['heroicons', 'lucide', 'mdi', 'tabler']);
    expect((new LaravelIconifyApi)->prefixes())->toBe(['heroicons', 'lucide', 'mdi', 'tabler']);
});

it('covers path generation', function () {
    config()->set('iconify-api.route_path', 'iconify');
    expect((new LaravelIconifyApi)->path())->toBe('iconify/api');

    config()->set('iconify-api.route_path', 'iconify/');
    expect((new LaravelIconifyApi)->path())->toBe('iconify/api');
});

it('does not conflate icon set prefixes that PHP reads as equal numbers', function () {
    $base = temporaryDirectory();

    writeSplitSet($base.'/@iconify-json', '1e2');
    mkdir($base.'/@iconify/json/json', 0777, true);
    writeCombinedSet($base.'/@iconify/json/json', '100');
    writeCombinedSet($base.'/@iconify/json/json', '9');

    useIconSources([
        ['source' => 'npm-icon-sets', 'path' => $base],
        ['source' => 'npm-collection', 'path' => $base],
    ]);

    // `'1e2' == '100'` is true, so a loose in_array() drops one of two real icon sets,
    // and SORT_REGULAR would then order what is left numerically.
    expect((new LaravelIconifyApi)->prefixes())->toBe(['100', '1e2', '9']);
});

it('keeps a route domain whose string value is falsy', function () {
    config()->set('iconify-api.route_domain', '0');

    expect((new LaravelIconifyApi)->domain())->toBe('0');
});
