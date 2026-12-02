<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\Facades\LaravelIconifyApi;
use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetResolver as IconSetResolverContract;
use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\InstalledPackages;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetNotFoundException;
use AbeTwoThree\LaravelIconifyApi\LaravelIconifyApiServiceProvider;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\View\ViewException;

beforeEach(function () {
    // A fresh array store per test, so no icon cached by an earlier run can stand in for a source read.
    config()->set('iconify-api.cache_store', 'array');
});

it('renders and serves icons from a composer-only install', function () {
    useIconSources([['source' => 'composer-icon-sets'], ['source' => 'composer-collection']]);

    expect(icon('heroicons:clock'))->toContain('<svg ')
        ->and(app(IconSetResolverContract::class)->resolve('heroicons')->source)->toBe('composer-icon-sets');

    test()->get(route('iconify-api.set-json.show', ['set' => 'heroicons', 'icons' => 'clock']))
        ->assertOk()
        ->assertJsonPath('icons.clock.body', fn (mixed $body): bool => is_string($body));
});

it('reads collection info from a composer single set', function () {
    useIconSources([['source' => 'composer-icon-sets'], ['source' => 'composer-collection']]);

    $installPath = (string) app(InstalledPackages::class)->installPath('iconify-set/heroicons');
    /** @var array{name: string} $info */
    $info = json_decode((string) file_get_contents($installPath.'/info.json'), true, flags: JSON_THROW_ON_ERROR);

    $response = test()->get(route('iconify-api.collections.show', ['prefix' => 'heroicons']));

    $response->assertOk();

    expect($response->json('name'))->toBeString()->not->toBeEmpty()->toBe($info['name']);
});

it('lists a prefix installed by npm and composer once', function () {
    useIconSources([
        ['source' => 'npm-icon-sets', 'path' => nodeModulesPath()],
        ['source' => 'composer-icon-sets'],
    ]);

    expect(array_count_values(LaravelIconifyApi::prefixes())['heroicons'] ?? 0)->toBe(1)
        ->and(LaravelIconifyApi::prefixes())->toBe(['heroicons', 'mdi']);
});

it('deprecates a leftover icons_location config', function () {
    $this->withoutDeprecationHandling();
    config()->set('iconify-api.icons_location', nodeModulesPath());

    expect(fn () => app()->register(LaravelIconifyApiServiceProvider::class, force: true))
        ->toThrow(function (ErrorException $exception) {
            expect($exception->getMessage())->toBe(
                'The iconify-api.icons_location config was replaced by iconify-api.sources in 2.0. '
                .'Its value is still used as the path of the npm sources until 3.0. '
                .'Move it into iconify-api.sources and remove icons_location from config/iconify-api.php. '
                .'See https://github.com/abetwothree/laravel-iconify-api#upgrading-to-20'
            );
        });
});

it('deprecates a leftover icons_location config while the package is disabled', function () {
    $this->withoutDeprecationHandling();
    config()->set('iconify-api.enabled', false);
    config()->set('iconify-api.icons_location', nodeModulesPath());

    // icon() still applies the shim to a disabled package, so the notice must not wait for the full boot.
    expect(fn () => app()->register(LaravelIconifyApiServiceProvider::class, force: true))
        ->toThrow(ErrorException::class, 'The iconify-api.icons_location config was replaced by iconify-api.sources in 2.0.');
});

it('stays silent when icons_location is not a non-empty string', function (mixed $location) {
    $this->withoutDeprecationHandling();
    $root = temporaryDirectory();
    writeSplitSet($root.'/@iconify-json', 'brand', ['star' => ['body' => '<path d="M0 0h24v24H0z"/>']]);
    useIconSources([['source' => 'npm-icon-sets', 'path' => $root]]);
    config()->set('iconify-api.icons_location', $location);

    // Called bare: with deprecation handling off, the notice or any other exception fails the test.
    app()->register(LaravelIconifyApiServiceProvider::class, force: true);
    app()->forgetScopedInstances();

    // The shim stays off, so the npm source keeps its configured path.
    expect(icon('brand:star'))->toContain('<svg ');
})->with([
    'absent' => null,
    'empty string' => '',
]);

it('ships no icons_location default, so the v1 shim is off for a fresh install', function () {
    $defaults = require dirname(__DIR__, 2).'/config/iconify-api.php';

    expect($defaults)->toBeArray()->not->toHaveKey('icons_location')
        ->and(config('iconify-api.icons_location'))->toBeNull();
});

it('keeps rendering from a v1 icons_location folder', function () {
    $legacy = temporaryDirectory();
    writeSplitSet($legacy.'/@iconify-json', 'brand', ['star' => ['body' => '<path d="M0 0h24v24H0z"/>']]);
    config()->set('iconify-api.icons_location', $legacy);

    // Boots like an app whose published v1 config still holds the key: the notice is logged, never thrown.
    app()->register(LaravelIconifyApiServiceProvider::class, force: true);
    app()->forgetScopedInstances();

    expect(icon('brand:star'))->toContain('<svg ');
});

it('no longer exposes a file through a crafted collection prefix', function () {
    $root = temporaryDirectory();
    // A whole, valid set behind the traversal, so only the prefix guards stand between the request and the marker.
    writeSplitSet($root, 'secret');
    file_put_contents($root.'/secret/info.json', '{"name":"leak-marker"}');
    mkdir($root.'/node/@iconify-json', 0777, true);
    useIconSources([['source' => 'npm-icon-sets', 'path' => $root.'/node']]);

    // v1 joined the prefix onto `{icons_location}/@iconify-json/`, which here resolves to root/secret/info.json.
    test()->get(route('iconify-api.collections.show', ['prefix' => '../../secret']))
        ->assertNotFound()
        ->assertJsonPath('error', 'Could not find the icons file for the set: ../../secret')
        ->assertDontSee('leak-marker');
});

it('answers an unknown set with a json 404 on every api route', function (string $route, array $parameters) {
    test()->get(route($route, $parameters))
        ->assertNotFound()
        ->assertExactJson(['error' => 'Could not find the icons file for the set: not-a-set']);
})->with([
    'set json' => ['iconify-api.set-json.show', ['set' => 'not-a-set', 'icons' => 'x']],
    'set icons json' => ['iconify-api.set-icons-json.show', ['set' => 'not-a-set', 'icons' => 'x']],
    'collection' => ['iconify-api.collections.show', ['prefix' => 'not-a-set']],
]);

it('answers a collection prefix that is not valid utf-8 with a json 404', function () {
    // Only the query string can carry it: Laravel answers a malformed path with a 400 before routing.
    test()->get(route('iconify-api.collections.show', ['prefix' => "\xFF"]))
        ->assertNotFound()
        ->assertExactJson(['error' => "Could not find the icons file for the set: \u{FFFD}"]);
});

it('still throws for an unknown set outside the api', function (Closure $render) {
    expect($render)->toThrow(IconSetNotFoundException::class, 'Could not find the icons file for the set: not-a-set');
})->with([
    'helper' => fn () => icon('not-a-set:x'),
    'facade' => fn () => LaravelIconifyApi::icon('not-a-set:x'),
]);

it('keeps the unknown set exception inside the view exception of x-icon', function () {
    expect(fn () => Blade::render('<x-icon name="not-a-set:x" />'))
        ->toThrow(function (ViewException $exception) {
            expect($exception->getPrevious())->toBeInstanceOf(IconSetNotFoundException::class);
        });
});

it('leaves an unknown set in an app page a server error', function () {
    // The exception has no render(), so only the api controllers turn it into a 404.
    Route::get('/unknown-set-page', fn () => Blade::render('<x-icon name="not-a-set:x" />'));

    $response = test()->get('/unknown-set-page')->assertStatus(500);

    expect($response->exception)->toBeInstanceOf(ViewException::class)
        ->and($response->exception?->getPrevious())->toBeInstanceOf(IconSetNotFoundException::class);
});

it('leaves a broken sources entry a server error on the api', function () {
    useIconSources([['source' => 'npm-icon-sets']]);

    // A config mistake is not an unknown set, so it must not hide behind the 404.
    $response = test()->get(route('iconify-api.set-json.show', ['set' => 'heroicons', 'icons' => 'clock']))
        ->assertStatus(500);

    expect($response->exception)->toBeInstanceOf(InvalidArgumentException::class)
        ->and($response->exception?->getMessage())->toBe('iconify-api.sources.0 (npm-icon-sets) needs a path.');
});

it('renders a hand-authored set whose prefix upstream would not fetch', function () {
    $root = temporaryDirectory();
    writeSplitSet($root, 'myIcons', ['star' => ['body' => '<path d="M0 0h24v24H0z"/>']]);
    useIconSources([['source' => 'path', 'path' => $root]]);

    expect(icon('myIcons:star'))->toContain('<svg ');
});

it('serves a hand-authored set without a usable prefix or lastModified', function (array $root) {
    $path = temporaryDirectory();
    mkdir($path.'/bare');
    file_put_contents($path.'/bare/icons.json', json_encode($root + [
        'icons' => ['star' => ['body' => '<path d="M0 0h24v24H0z"/>']],
        'aliases' => [],
    ], JSON_THROW_ON_ERROR));
    useIconSources([['source' => 'path', 'path' => $path]]);

    // Upstream copies lastModified only when truthy; the prefix fallback is this package's choice for hand-made sets.
    test()->get(route('iconify-api.set-json.show', ['set' => 'bare', 'icons' => 'star']))
        ->assertOk()
        ->assertJsonPath('prefix', 'bare')
        ->assertJsonMissingPath('lastModified')
        ->assertJsonPath('icons.star.body', '<path d="M0 0h24v24H0z"/>');
})->with([
    'no lastModified' => [['prefix' => 'bare']],
    'a falsy lastModified' => [['prefix' => 'bare', 'lastModified' => 0]],
    'no prefix' => [[]],
    'a prefix that is not a string' => [['prefix' => 7]],
]);

it('reads the new release folder after a deploy and never caches a path', function () {
    $icons = [
        'star' => ['body' => '<path d="M0 0h24v24H0z"/>'],
        'moon' => ['body' => '<path d="M1 1h22v22H1z"/>'],
    ];

    $releaseA = temporaryDirectory();
    writeSplitSet($releaseA.'/@iconify-json', 'brand', $icons);
    useIconSources([['source' => 'npm-icon-sets', 'path' => $releaseA]]);

    expect(icon('brand:star'))->toContain('<svg ');

    File::deleteDirectory($releaseA);

    $releaseB = temporaryDirectory();
    writeSplitSet($releaseB.'/@iconify-json', 'brand', $icons);
    useIconSources([['source' => 'npm-icon-sets', 'path' => $releaseB]]);

    // Release A never rendered this icon, so only a read of release B can produce it.
    expect(icon('brand:moon'))->toContain('<svg ');

    $keys = cachedKeys();
    expect($keys)->not->toBeEmpty();

    foreach ($keys as $key) {
        $value = var_export(Cache::store('array')->get($key), true);

        foreach ([basename($releaseA), basename($releaseB)] as $release) {
            expect($key)->not->toContain($release)
                ->and($value)->not->toContain($release);
        }
    }
});

it('reads a set from a new sources folder once the scoped instances are forgotten', function () {
    $icons = ['star' => ['body' => '<path d="M0 0h24v24H0z"/>']];

    $first = temporaryDirectory();
    writeSplitSet($first, 'first', $icons);
    useIconSources([['source' => 'path', 'path' => $first]]);

    // Resolves the facade root, which outlives the request scope just as it would on an Octane worker.
    expect(icon('first:star'))->toContain('<svg ')
        ->and(LaravelIconifyApi::prefixes())->toBe(['first']);

    $second = temporaryDirectory();
    writeSplitSet($second, 'second', $icons);
    useIconSources([['source' => 'path', 'path' => $second]]);

    expect(icon('second:star'))->toContain('<svg ')
        ->and(LaravelIconifyApi::prefixes())->toBe(['second']);
});

it('serves a split set that ships without info.json', function () {
    $root = temporaryDirectory();
    writeSplitSet($root, 'bare', ['star' => ['body' => '<path d="M0 0h24v24H0z"/>']]);
    unlink($root.'/bare/info.json');
    useIconSources([['source' => 'path', 'path' => $root]]);

    expect(icon('bare:star'))->toContain('<svg ');

    test()->get(route('iconify-api.collections.show', ['prefix' => 'bare']))
        ->assertOk()
        ->assertExactJson(['prefix' => 'bare']);

    test()->get(route('iconify-api.collections.index'))
        ->assertOk()
        ->assertExactJson(['bare' => ['prefix' => 'bare']]);
});

it('lists only the prefixes a source can serve on the collections route', function () {
    $root = temporaryDirectory();
    writeCombinedSet($root, 'bad..name');
    writeCombinedSet($root, 'good');
    useIconSources([['source' => 'path', 'path' => $root]]);

    $response = test()->get(route('iconify-api.collections.index'));

    $response->assertOk();

    expect(array_keys($response->json()))->toBe(['good']);
});
