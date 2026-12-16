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

it('shows the remote fallback as off by default', function () {
    expect(iconifyAboutSection()['remote_fallback'])->toBe('off');
});

it('shows the remote fallback as off without a cache store', function () {
    config()->set('iconify-api.remote_fallback.enabled', true);
    config()->set('iconify-api.cache_store', '');

    expect(iconifyAboutSection()['remote_fallback'])->toBe('off (no cache store)');
});

it('lists the remote fallback hosts when it is on', function () {
    config()->set('iconify-api.remote_fallback.enabled', true);
    config()->set('iconify-api.cache_store', 'array');

    expect(iconifyAboutSection()['remote_fallback'])
        ->toBe('on: https://api.iconify.design, https://api2.iconify.design');
});

it('reports a broken remote fallback config in php artisan about', function () {
    config()->set('iconify-api.remote_fallback', ['enabled' => true, 'hosts' => []]);

    expect(iconifyAboutSection()['remote_fallback'])
        ->toBe('The iconify-api.remote_fallback.hosts config must be a non-empty list of http or https URLs with no credentials, query or fragment.');
});

it('shows the log channel, or off', function (mixed $channel, string $shown) {
    config()->set('iconify-api.log_channel', $channel);

    expect(iconifyAboutSection()['log_channel'])->toBe($shown);
})->with([
    'unset' => [null, 'off'],
    'empty' => ['', 'off'],
    'a channel' => ['stack', 'stack'],
    'not a string' => [
        ['daily'],
        'The iconify-api.log_channel config must be a log channel name, or null to turn package logging off.',
    ],
]);

it('flags a log channel that config/logging.php does not define', function () {
    config()->set('iconify-api.log_channel', 'nope');

    expect(iconifyAboutSection()['log_channel'])->toBe('nope (not defined in config/logging.php)');
});
