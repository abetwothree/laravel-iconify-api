<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\Logging\PackageLogger;
use Illuminate\Cache\ArrayStore;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Psr\Log\LogLevel;

beforeEach(function () {
    config()->set('iconify-api.cache_store', 'array');
});

/**
 * Starts the next request: scoped instances, the logger among them, are built again on their next resolve.
 */
function nextRequestLogger(): PackageLogger
{
    app()->forgetScopedInstances();

    return app(PackageLogger::class);
}

it('logs nothing while log_channel is null', function () {
    $lines = listenForAnyLogLine();
    $logger = app(PackageLogger::class);

    $logger->log(LogLevel::WARNING, 'Plain.');
    $logger->logOnce(['k'], LogLevel::WARNING, 'Keyed.');

    expect($lines)->toHaveCount(0);
});

it('logs nothing while log_channel is empty or missing', function (Closure $configure) {
    $configure();
    $lines = listenForAnyLogLine();
    $logger = app(PackageLogger::class);

    $logger->log(LogLevel::WARNING, 'Plain.');
    $logger->logOnce(['k'], LogLevel::WARNING, 'Keyed.');

    expect($lines)->toHaveCount(0);
})->with([
    // A Closure-typed parameter receives each row as is, so the row itself is the callback.
    'empty' => fn () => config()->set('iconify-api.log_channel', ''),
    'missing' => function () {
        $config = config()->array('iconify-api');
        unset($config['log_channel']);
        config()->set('iconify-api', $config);
    },
]);

it('writes each call to the configured channel at its level', function () {
    $logs = capturePackageLogs();
    $logger = app(PackageLogger::class);

    $logger->log(LogLevel::NOTICE, 'Hello.', ['prefix' => 'mdi']);
    $logger->log(LogLevel::NOTICE, 'Hello.', ['prefix' => 'mdi']);

    expect(loggedLines($logs))->toBe([
        ['notice', 'Hello.', ['prefix' => 'mdi']],
        ['notice', 'Hello.', ['prefix' => 'mdi']],
    ]);
});

it('logs a keyed message once per day, across requests', function () {
    $logs = capturePackageLogs();
    $logger = app(PackageLogger::class);

    $logger->logOnce(['remote-loaded', 'mdi'], LogLevel::NOTICE, 'Once.');
    $logger->logOnce(['remote-loaded', 'mdi'], LogLevel::NOTICE, 'Once.');
    nextRequestLogger()->logOnce(['remote-loaded', 'mdi'], LogLevel::NOTICE, 'Once.');

    expect(loggedLines($logs))->toBe([['notice', 'Once.', []]]);

    $this->travel(PackageLogger::REPEAT_WINDOW_SECONDS + 1)->seconds();
    nextRequestLogger()->logOnce(['remote-loaded', 'mdi'], LogLevel::NOTICE, 'Once.');

    expect(loggedLines($logs))->toBe([['notice', 'Once.', []], ['notice', 'Once.', []]]);
});

it('logs different keys separately', function () {
    $logs = capturePackageLogs();
    $logger = app(PackageLogger::class);

    $logger->logOnce(['a:b', 'c'], LogLevel::WARNING, 'First.');
    $logger->logOnce(['a', 'b:c'], LogLevel::WARNING, 'Second.');

    expect(loggedLines($logs))->toBe([['warning', 'First.', []], ['warning', 'Second.', []]]);
});

it('keeps keys with invalid UTF-8 bytes apart, once each', function () {
    $logs = capturePackageLogs();
    $logger = app(PackageLogger::class);

    $logger->logOnce(['unsafe-body', 'x', "\xB1"], LogLevel::WARNING, 'First.');
    $logger->logOnce(['unsafe-body', 'x', "\xB2"], LogLevel::WARNING, 'Second.');
    $logger->logOnce(['unsafe-body', 'x', "\xB1"], LogLevel::WARNING, 'First.');

    expect(loggedLines($logs))->toBe([['warning', 'First.', []], ['warning', 'Second.', []]]);
});

it('logs a line again once a write that failed is fixed', function () {
    config()->set('iconify-api.log_channel', 'iconify-test');
    // A directory as the file path makes StreamHandler throw, as a log path the app cannot write would.
    config()->set('logging.channels.iconify-test', ['driver' => 'single', 'path' => __DIR__]);
    $logger = app(PackageLogger::class);

    expect(fn () => $logger->logOnce(['k'], LogLevel::WARNING, 'Kept.'))->toThrow(UnexpectedValueException::class);

    Log::forgetChannel('iconify-test');
    $logs = capturePackageLogs();
    $logger->logOnce(['k'], LogLevel::WARNING, 'Kept.');

    expect(loggedLines($logs))->toBe([['warning', 'Kept.', []]]);
});

it('logs a line again once a cache claim that failed is fixed', function () {
    $logs = capturePackageLogs();
    $store = new class extends ArrayStore
    {
        public bool $down = true;

        /**
         * Fails while the store is down, as a cache backend that cannot be reached would.
         */
        public function add(string $key, mixed $value, int $seconds): bool
        {
            if ($this->down) {
                throw new RuntimeException('The cache is down.');
            }

            return $this->get($key) === null && $this->put($key, $value, $seconds);
        }
    };
    Cache::extend('flaky', fn () => Cache::repository($store));
    config()->set('cache.stores.flaky', ['driver' => 'flaky']);
    config()->set('iconify-api.cache_store', 'flaky');
    $logger = app(PackageLogger::class);

    expect(fn () => $logger->logOnce(['k'], LogLevel::WARNING, 'Kept.'))
        ->toThrow(RuntimeException::class, 'The cache is down.');

    $store->down = false;
    $logger->logOnce(['k'], LogLevel::WARNING, 'Kept.');

    expect(loggedLines($logs))->toBe([['warning', 'Kept.', []]]);
});

it('marks nothing while logging is off', function () {
    app(PackageLogger::class)->logOnce(['k'], LogLevel::WARNING, 'Unseen.');

    $logs = capturePackageLogs();
    nextRequestLogger()->logOnce(['k'], LogLevel::WARNING, 'Seen.');

    expect(loggedLines($logs))->toBe([['warning', 'Seen.', []]]);
});

it('skips repeats only within a request when no cache store keeps the marks', function (string $store) {
    $logs = capturePackageLogs();
    config()->set('cache.stores.discard', ['driver' => 'null']);
    config()->set('iconify-api.cache_store', $store);
    $logger = nextRequestLogger();

    $logger->logOnce(['k'], LogLevel::WARNING, 'Repeated.');
    $logger->logOnce(['k'], LogLevel::WARNING, 'Repeated.');

    expect(loggedLines($logs))->toHaveCount(1);

    nextRequestLogger()->logOnce(['k'], LogLevel::WARNING, 'Repeated.');

    expect(loggedLines($logs))->toHaveCount(2);
})->with([
    'no cache store' => '',
    'a null driver store' => 'discard',
]);

it('is shared within a request only', function () {
    $logger = app(PackageLogger::class);

    expect(app(PackageLogger::class))->toBe($logger)
        ->and(nextRequestLogger())->not->toBe($logger);
});

it('rejects a log_channel that is not a string', function (mixed $channel) {
    config()->set('iconify-api.log_channel', $channel);

    expect(fn () => app(PackageLogger::class))->toThrow(
        InvalidArgumentException::class,
        'The iconify-api.log_channel config must be a log channel name, or null to turn package logging off.',
    );
})->with([
    'array' => [['daily']],
    'int' => [1],
    'bool' => [true],
]);
