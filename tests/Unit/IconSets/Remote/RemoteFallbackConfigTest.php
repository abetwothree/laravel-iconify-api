<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetLayout;
use AbeTwoThree\LaravelIconifyApi\IconSets\Remote\RemoteFallbackConfig;

it('is off with the default hosts when the config has no remote_fallback block', function () {
    config()->set('iconify-api.remote_fallback', null);
    $config = RemoteFallbackConfig::fromConfig();

    expect($config->enabled)->toBeFalse()
        ->and($config->hosts)->toBe(RemoteFallbackConfig::DEFAULT_HOSTS)
        ->and($config->timeout)->toBe(2.0);
});

it('rejects hosts that are not http or https urls', function (mixed $hosts) {
    config()->set('iconify-api.remote_fallback', ['enabled' => true, 'hosts' => $hosts]);

    expect(fn () => RemoteFallbackConfig::fromConfig())->toThrow(InvalidArgumentException::class,
        'The iconify-api.remote_fallback.hosts config must be a non-empty list of http or https URLs with no credentials, query or fragment.');
})->with([[[]], [['ftp://x.test']], [['not a url']], [[42]], ['https://api.iconify.design'], [['a' => 'https://x.test']],
    'userinfo' => [['https://user:secret@x.test']],
    'username only' => [['https://user@x.test']],
    'query' => [['https://x.test/api?key=1']],
    'fragment' => [['https://x.test/api#frag']],
    'valid then invalid' => [['https://ok.test', 'https://user:pw@bad.test']],
]);

it('accepts a host whose scheme is upper case', function () {
    config()->set('iconify-api.remote_fallback', ['enabled' => true, 'hosts' => ['HTTPS://x.test']]);

    expect(RemoteFallbackConfig::fromConfig()->hosts)->toBe(['HTTPS://x.test']);
});

it('rejects an enabled value that is not a boolean', function () {
    config()->set('iconify-api.remote_fallback.enabled', '1');

    expect(fn () => RemoteFallbackConfig::fromConfig())->toThrow(InvalidArgumentException::class);
});

it('ignores invalid hosts while the fallback is off', function () {
    config()->set('iconify-api.remote_fallback', ['enabled' => false, 'hosts' => []]);

    expect(RemoteFallbackConfig::fromConfig()->enabled)->toBeFalse();
});

it('uses the defaults for a missing hosts or timeout key', function () {
    config()->set('iconify-api.remote_fallback', ['enabled' => true]);
    $config = RemoteFallbackConfig::fromConfig();

    expect($config->hosts)->toBe(RemoteFallbackConfig::DEFAULT_HOSTS)
        ->and($config->timeout)->toBe(RemoteFallbackConfig::DEFAULT_TIMEOUT);
});

it('reads configured hosts and an integer timeout as a float', function () {
    config()->set('iconify-api.remote_fallback', ['enabled' => true, 'hosts' => ['https://x.test/api'], 'timeout' => 5]);
    $config = RemoteFallbackConfig::fromConfig();

    expect($config->hosts)->toBe(['https://x.test/api'])
        ->and($config->timeout)->toBe(5.0);
});

it('rejects a timeout that is not above zero', function (mixed $timeout) {
    config()->set('iconify-api.remote_fallback', ['enabled' => true, 'timeout' => $timeout]);

    expect(fn () => RemoteFallbackConfig::fromConfig())->toThrow(InvalidArgumentException::class,
        'The iconify-api.remote_fallback.timeout config must be a finite number of seconds above 0.');
})->with([0, -1, '2', NAN, INF, -INF]);

it('is inactive without a cache store', function () {
    config()->set('iconify-api.remote_fallback.enabled', true);
    config()->set('iconify-api.cache_store', '');

    expect(RemoteFallbackConfig::fromConfig()->active())->toBeFalse();
});

it('is active when enabled with a cache store', function () {
    config()->set('iconify-api.remote_fallback.enabled', true);
    config()->set('iconify-api.cache_store', 'array');

    expect(RemoteFallbackConfig::fromConfig()->active())->toBeTrue();
});

it('resolves a fresh config from the container each time', function () {
    config()->set('iconify-api.remote_fallback.enabled', false);
    expect(app(RemoteFallbackConfig::class)->enabled)->toBeFalse();

    config()->set('iconify-api.remote_fallback.enabled', true);
    expect(app(RemoteFallbackConfig::class)->enabled)->toBeTrue();
});

it('keys remote sets on the host list', function () {
    $a = new RemoteFallbackConfig(true, ['https://a.test'], 2.0);
    $b = new RemoteFallbackConfig(true, ['https://b.test'], 2.0);

    expect($a->iconSet('mdi')->cacheToken())->toBe(substr(hash('sha256', "remote\0https://a.test"), 0, 16))
        ->and($a->hostsToken())->not->toBe($b->hostsToken())
        ->and($a->iconSet('mdi')->layout)->toBe(IconSetLayout::Remote);
});
