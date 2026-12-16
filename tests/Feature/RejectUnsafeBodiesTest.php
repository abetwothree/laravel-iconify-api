<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\Facades\LaravelIconifyApi;

/**
 * Installs a temp npm set with one unsafe icon as the only source and returns the set's prefix.
 */
function installUnsafeSet(): string
{
    $prefix = 'unsafe-'.bin2hex(random_bytes(4));
    $base = temporaryDirectory();

    writeSplitSet($base.'/@iconify-json', $prefix, [
        'bad' => ['body' => '<path onload="alert(1)" d="M0 0h24v24H0z"/>'],
    ]);

    useIconSources([['source' => 'npm-icon-sets', 'path' => $base]]);

    return $prefix;
}

it('renders an unsafe body while reject_unsafe_bodies is off', function () {
    $prefix = installUnsafeSet();

    expect(LaravelIconifyApi::icon("{$prefix}:bad"))->toContain('onload=');
});

it('renders nothing for an unsafe body while reject_unsafe_bodies is on', function () {
    config()->set('iconify-api.reject_unsafe_bodies', true);
    $prefix = installUnsafeSet();

    expect(LaravelIconifyApi::icon("{$prefix}:bad"))->toBe('');
});

it('stops serving a cached unsafe body as soon as reject_unsafe_bodies is turned on', function () {
    $prefix = installUnsafeSet();

    // Caches the found body under the switch-off key.
    expect(LaravelIconifyApi::icon("{$prefix}:bad"))->toContain('onload=');

    config()->set('iconify-api.reject_unsafe_bodies', true);

    expect(LaravelIconifyApi::icon("{$prefix}:bad"))->toBe('');
});
