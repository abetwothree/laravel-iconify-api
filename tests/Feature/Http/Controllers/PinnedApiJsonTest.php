<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Asserts that no value the package cached comes back as an object from a store that refuses classes.
 */
$assertNoObjectsCached = function (): void {
    foreach (cachedKeys() as $key) {
        expect(Cache::store('array')->get($key))->not->toBeObject();
    }
};

beforeEach(function () {
    config()->set('cache.stores.array.serialize', true);
    config()->set('cache.serializable_classes', false);
    config()->set('iconify-api.cache_store', 'array');

    $root = temporaryDirectory();
    file_put_contents($root.'/pinned.json', json_encode([
        'prefix' => 'pinned',
        'info' => ['name' => 'Pinned', 'total' => 2, 'author' => ['name' => 'Tests'], 'license' => ['title' => 'MIT'],
            'height' => 24, 'displayHeight' => 18, 'category' => 'Tests', 'palette' => false],
        'lastModified' => 1700000000,
        'icons' => [
            '24' => ['body' => '<path d="M0 0h24v24H0z"/>'],
            'star' => ['body' => '<path d="M12 2l3 7h7l-6 4 2 8-6-5-6 5 2-8-6-4h7z"/>', 'width' => 20],
        ],
        'aliases' => ['star-flipped' => ['parent' => 'star', 'hFlip' => true]],
        'left' => -2, 'top' => -1, 'width' => 24, 'height' => 24,
    ], JSON_THROW_ON_ERROR));
    useIconSources([['source' => 'path', 'path' => $root]]);
});

it('answers the icon json byte for byte, cold and warm', function () use ($assertNoObjectsCached) {
    $url = '/iconify/api/pinned.json?icons=24,star-flipped,nope,nope';
    $expected = '{"prefix":"pinned","lastModified":1700000000,"left":-2,"top":-1,"width":24,"height":24,"icons":{"24":{"body":"<path d=\"M0 0h24v24H0z\"\/>"},"star":{"body":"<path d=\"M12 2l3 7h7l-6 4 2 8-6-5-6 5 2-8-6-4h7z\"\/>","width":20}},"aliases":{"star-flipped":{"parent":"star","hFlip":true}},"not_found":["nope"]}';

    expect($this->get($url)->getContent())->toBe($expected);
    $assertNoObjectsCached();

    app()->forgetScopedInstances();
    expect($this->get($url)->getContent())->toBe($expected);
});

it('answers the icon json byte for byte on the icons.json route', function () use ($assertNoObjectsCached) {
    $url = '/iconify/api/pinned/icons.json?icons=24,star-flipped,nope,nope';
    $expected = '{"prefix":"pinned","lastModified":1700000000,"left":-2,"top":-1,"width":24,"height":24,"icons":{"24":{"body":"<path d=\"M0 0h24v24H0z\"\/>"},"star":{"body":"<path d=\"M12 2l3 7h7l-6 4 2 8-6-5-6 5 2-8-6-4h7z\"\/>","width":20}},"aliases":{"star-flipped":{"parent":"star","hFlip":true}},"not_found":["nope"]}';

    expect($this->get($url)->getContent())->toBe($expected);
    $assertNoObjectsCached();

    app()->forgetScopedInstances();
    expect($this->get($url)->getContent())->toBe($expected);
});

it('answers the collections json byte for byte', function () use ($assertNoObjectsCached) {
    $expected = '{"pinned":{"name":"Pinned","total":2,"author":{"name":"Tests"},"license":{"title":"MIT"},"height":24,"displayHeight":18,"category":"Tests","palette":false,"prefix":"pinned"}}';

    expect($this->get('/iconify/api/collections')->getContent())->toBe($expected);
    $assertNoObjectsCached();

    app()->forgetScopedInstances();
    expect($this->get('/iconify/api/collections')->getContent())->toBe($expected);
});

it('answers the collection json byte for byte', function () use ($assertNoObjectsCached) {
    $url = '/iconify/api/collection?prefix=pinned';
    $expected = '{"name":"Pinned","total":2,"author":{"name":"Tests"},"license":{"title":"MIT"},"height":24,"displayHeight":18,"category":"Tests","palette":false,"prefix":"pinned"}';

    expect($this->get($url)->getContent())->toBe($expected);
    $assertNoObjectsCached();

    app()->forgetScopedInstances();
    expect($this->get($url)->getContent())->toBe($expected);
});

it('answers a remote set json byte for byte, cold, warm and during an outage', function () use ($assertNoObjectsCached) {
    useIconSources([]);
    config()->set('iconify-api.remote_fallback.enabled', true);
    config()->set('iconify-api.remote_fallback.hosts', ['https://one.test']);

    $this->collections = fn () => Http::response(['lucide' => []]);
    $this->icons = fn () => Http::response([
        'prefix' => 'lucide',
        'lastModified' => 1700000000,
        'width' => 24,
        'height' => 24,
        'icons' => [
            'package' => ['body' => '<path d="M12 2v20"/>'],
            'box' => ['body' => '<path d="M2 2h20v20H2z"/>'],
        ],
        'aliases' => ['pkg' => ['parent' => 'package']],
    ]);
    Http::fake([
        'one.test/collections' => fn (Request $request) => (test()->collections)($request),
        'one.test/lucide.json*' => fn (Request $request) => (test()->icons)($request),
    ]);

    $url = '/iconify/api/lucide.json?icons=package,pkg';
    $expected = '{"prefix":"lucide","lastModified":1700000000,"width":24,"height":24,"icons":{"package":{"body":"<path d=\"M12 2v20\"\/>"}},"aliases":{"pkg":{"parent":"package"}},"not_found":[]}';

    expect($this->get($url)->getContent())->toBe($expected);
    $assertNoObjectsCached();

    app()->forgetScopedInstances();
    expect($this->get($url)->getContent())->toBe($expected);

    app()->forgetScopedInstances();
    $this->icons = fn () => Http::response(null, 500);

    expect($this->get('/iconify/api/lucide.json?icons=package,box')->getContent())->toBe('{"prefix":"lucide","lastModified":1700000000,"width":24,"height":24,"icons":{"package":{"body":"<path d=\"M12 2v20\"\/>"}},"aliases":[],"not_found":["box"]}');
});
