<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\Facades\LaravelIconifyApi;

use function AbeTwoThree\LaravelIconifyApi\icon as namespacedIcon;

use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetNotFoundException;
use AbeTwoThree\LaravelIconifyApi\IconSets\Remote\RemoteIconSets;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\View\ViewException;

beforeEach(function () {
    config()->set('iconify-api.cache_store', 'array');
    config()->set('iconify-api.remote_fallback.enabled', true);
    config()->set('iconify-api.remote_fallback.hosts', ['https://one.test']);
    useIconSources([]);

    $this->collections = fn () => Http::response(['lucide' => []]);
    $this->icons = fn () => Http::response([
        'prefix' => 'lucide',
        'lastModified' => 1700000000,
        'width' => 24,
        'height' => 24,
        'icons' => ['package' => ['body' => '<path d="M12 2v20"/>']],
    ]);

    Http::fake([
        'one.test/collections' => fn (Request $request) => (test()->collections)($request),
        'one.test/lucide.json*' => fn (Request $request) => (test()->icons)($request),
    ]);
});

it('renders the same svg through every entry point for a remote set', function () {
    $helper = icon('lucide:package');

    expect($helper)->toContain('<svg ')
        ->and(namespacedIcon('lucide:package'))->toBe($helper)
        ->and(LaravelIconifyApi::icon('lucide:package'))->toBe($helper)
        ->and(Blade::render('<x-icon name="lucide:package" />', [], true))->toBe($helper);
});

it('serves a remote set from the icon api with the remote root fields', function (string $path) {
    $response = $this->get($path.'?icons=package');

    $response->assertOk()
        ->assertJsonPath('prefix', 'lucide')
        ->assertJsonPath('width', 24)
        ->assertJsonStructure(['icons' => ['package']]);

    expect(requestsTo('lucide.json'))->toBe(1);
})->with(['/iconify/api/lucide.json', '/iconify/api/lucide/icons.json']);

it('serves a cached icon at the root it was found under after the remote root changes', function () {
    $this->get('/iconify/api/lucide.json?icons=package')->assertOk();
    // A real second request gets a fresh scoped instance, which a second get() in one test does not.
    app()->forgetScopedInstances();
    $this->icons = fn () => Http::response([
        'prefix' => 'lucide',
        'width' => 32,
        'height' => 32,
        'icons' => ['star' => ['body' => '<path d="M1 1"/>']],
    ]);

    $this->get('/iconify/api/lucide.json?icons=package,star')
        ->assertOk()
        ->assertJsonPath('width', 32)
        ->assertJsonPath('icons.package.width', 24)
        ->assertJsonPath('icons.package.height', 24)
        ->assertJsonMissingPath('icons.star.width');
});

it('fetches the root once per api request even when found icons are not cached', function () {
    config()->set('iconify-api.found_cache_ttl', 0);

    $this->get('/iconify/api/lucide.json?icons=package')->assertOk();

    expect(requestsTo('lucide.json'))->toBe(1);
});

it('answers 200 with a rebuilt root when the cached summary is gone and every host is down', function () {
    $this->get('/iconify/api/lucide.json?icons=package')->assertOk();
    $summaryKey = collect(cachedKeys())->first(fn (string $key) => str_contains($key, ':meta:summary'));
    Cache::store('array')->forget($summaryKey);
    // A real second request gets a fresh scoped instance, which a second get() in one test does not.
    app()->forgetScopedInstances();
    $this->collections = fn () => Http::response('', 503);
    $this->icons = fn () => Http::response('', 503);
    $this->travel(RemoteIconSets::PREFIX_LIST_LIFETIME + 1)->seconds();

    $this->get('/iconify/api/lucide.json?icons=package')
        ->assertOk()
        ->assertJsonPath('prefix', 'lucide')
        ->assertJsonPath('width', 24)
        ->assertJsonPath('height', 24)
        ->assertJsonStructure(['icons' => ['package']]);
});

it('answers 404 for a set the hosts do not list', function () {
    $this->get('/iconify/api/made-up.json?icons=x')
        ->assertNotFound()
        ->assertJsonStructure(['error']);

    expect(requestsTo('/collections'))->toBe(1)
        ->and(requestsTo('made-up.json'))->toBe(0);
});

it('never goes remote for a set a source holds', function () {
    /** @var array{sources: list<array<string, mixed>>} $defaults */
    $defaults = require dirname(__DIR__, 2).'/config/iconify-api.php';
    useIconSources($defaults['sources']);

    expect(icon('heroicons:clock'))->toContain('<svg ')
        ->and(icon('heroicons:not-real'))->toBe('');

    Http::assertNothingSent();
});

it('sends nothing and throws when the fallback is off', function () {
    config()->set('iconify-api.remote_fallback.enabled', false);

    expect(thrownBy(fn () => icon('lucide:package')))->toBeInstanceOf(IconSetNotFoundException::class);

    Http::assertNothingSent();
});

it('throws a ViewException from <x-icon> when the hosts are down', function () {
    $this->collections = fn () => Http::response('', 503);

    Blade::render('<x-icon name="lucide:package" />', [], true);
})->throws(ViewException::class);

it('keeps the collection routes local', function () {
    expect($this->get('/iconify/api/collections')->json())->not->toHaveKey('lucide');

    $this->get('/iconify/api/collection?prefix=lucide')->assertNotFound();
});
