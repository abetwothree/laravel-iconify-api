<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\Facades\LaravelIconifyApi;
use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\InstalledPackages as InstalledPackagesContract;
use AbeTwoThree\LaravelIconifyApi\LaravelIconifyApiServiceProvider;
use AbeTwoThree\LaravelIconifyApi\Tests\Fixtures\Composer\FakeInstalledPackages;
use Illuminate\Foundation\Console\AboutCommand;

it('lists each source with the sets it found in php artisan about', function () {
    $two = temporaryDirectory();
    writeSplitSet($two, 'a');
    writeSplitSet($two, 'b');
    useIconSources([
        ['source' => 'path', 'path' => $two],
        ['source' => 'npm-icon-sets', 'path' => temporaryDirectory()],
    ]);

    $about = iconifyAboutSection();

    expect($about['sources'])->toBe('path: 2, npm-icon-sets: 0')
        ->and($about['cache_store'])->toBe(LaravelIconifyApi::cacheStore())
        ->and($about['version'])->toBeString()->not->toBeEmpty();
});

it('reports a broken sources config in php artisan about', function () {
    useIconSources([['source' => 'nope']]);

    expect(iconifyAboutSection()['sources'])->toBe('iconify-api.sources.0 is not a valid icon set source.');
});

it('shows the installed package version, or unknown without one', function () {
    app()->instance(InstalledPackagesContract::class, new FakeInstalledPackages([
        'abetwothree/laravel-iconify-api' => ['path' => '/x', 'version' => '9.9.9', 'type' => 'library'],
    ]));

    expect(iconifyAboutSection()['version'])->toBe('9.9.9');

    app()->instance(InstalledPackagesContract::class, new FakeInstalledPackages([]));

    expect(iconifyAboutSection()['version'])->toBe('unknown');
});

it('shows none when no sources are configured', function () {
    useIconSources([]);

    expect(iconifyAboutSection()['sources'])->toBe('none');
});

it('still shows the Iconify section while the package is disabled', function () {
    config()->set('iconify-api.enabled', false);
    AboutCommand::flushState();

    app()->register(LaravelIconifyApiServiceProvider::class, force: true);

    expect(iconifyAboutSection())->toHaveKeys(['version', 'cache_store', 'sources']);
});
