<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\Facades\LaravelIconifyApi;
use Illuminate\Support\Facades\Artisan;

/**
 * Runs `php artisan about --only=iconify --json` and returns the section.
 *
 * @return array<string, mixed>
 */
function iconifyAboutSection(): array
{
    Artisan::call('about', ['--only' => 'iconify', '--json' => true]);

    /** @var array{iconify: array<string, mixed>} $about */
    $about = json_decode(Artisan::output(), true);

    return $about['iconify'];
}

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
