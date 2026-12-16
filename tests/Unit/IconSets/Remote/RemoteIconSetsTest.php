<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\Cache\CacheRepository;
use AbeTwoThree\LaravelIconifyApi\Data\IconEntry;
use AbeTwoThree\LaravelIconifyApi\Data\RemotePrefixList;
use AbeTwoThree\LaravelIconifyApi\Icons\IconFinder;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetNotFoundException;
use AbeTwoThree\LaravelIconifyApi\IconSets\Remote\RemoteFallbackConfig;
use AbeTwoThree\LaravelIconifyApi\IconSets\Remote\RemoteIconSetClient;
use AbeTwoThree\LaravelIconifyApi\IconSets\Remote\RemoteIconSets;
use AbeTwoThree\LaravelIconifyApi\Logging\PackageLogger;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config()->set('iconify-api.cache_store', 'array');
    config()->set('iconify-api.remote_fallback.enabled', true);
    config()->set('iconify-api.remote_fallback.hosts', ['https://one.test']);
    Http::preventStrayRequests();
    $this->freezeSecond();

    $this->collections = fn () => Http::response(['lucide' => []]);
    $this->icons = fn () => Http::response(lucideBody());
    fakeRemoteHost('one.test');
});

/**
 * A remote answer for lucide: one icon, an alias of it, and an alias whose parent is missing.
 *
 * @return array<string, mixed>
 */
function lucideBody(): array
{
    return [
        'prefix' => 'lucide',
        'lastModified' => 1700000000,
        'width' => 24,
        'height' => 24,
        'icons' => ['package' => ['body' => '<path d="M12 2v20"/>']],
        'aliases' => ['pkg' => ['parent' => 'package'], 'orphan' => ['parent' => 'missing-parent']],
    ];
}

/**
 * Fakes a host's `collections` and `lucide.json` routes, answering through test()->collections and test()->icons.
 *
 * A test swaps those closures to change an answer mid-run; a second Http::fake() could not, as the first stub wins.
 */
function fakeRemoteHost(string $host): void
{
    Http::fake([
        "{$host}/collections" => fn (Request $request) => (test()->collections)($request),
        "{$host}/lucide.json*" => fn (Request $request) => (test()->icons)($request),
    ]);
}

/**
 * Builds the remote layer from the current config, as the container will.
 */
function remoteIconSets(): RemoteIconSets
{
    $config = RemoteFallbackConfig::fromConfig();

    return new RemoteIconSets(
        $config,
        new RemoteIconSetClient($config),
        new CacheRepository,
        app(IconFinder::class),
        app(PackageLogger::class),
    );
}

/**
 * The line a successful fetch of the lucide set from one.test logs.
 *
 * @return array{0: string, 1: string, 2: array<string, string>}
 */
function lucideLoadedLine(): array
{
    return [
        'notice',
        'Icon set "lucide" was loaded from https://one.test because no configured source holds it. '
        .'Install it, for example with composer require iconify-set/lucide.',
        ['prefix' => 'lucide', 'host' => 'https://one.test'],
    ];
}

/**
 * The line logged when every host answers 503.
 *
 * @return array{0: string, 1: string, 2: array<string, mixed>}
 */
function unreachableLine(): array
{
    return ['warning', 'The remote icon fallback could not reach any host.', [
        'hosts' => ['https://one.test'],
        'error' => 'Every remote icon host failed. Last error: HTTP 503 from https://one.test',
    ]];
}

/**
 * Whether the outage marker is set for the configured hosts.
 */
function remoteMarkedUnavailable(): bool
{
    return (new CacheRepository)->remoteHostsUnavailable(RemoteFallbackConfig::fromConfig()->hostsToken());
}

it('fetches a listed set and caches its icons and summary', function () {
    $notFound = IconSetNotFoundException::forPrefix('lucide');

    $icons = remoteIconSets()->find('lucide', ['package', 'pkg'], $notFound);

    expect($icons->get('package')?->icons)->toBe(['package' => ['body' => '<path d="M12 2v20"/>']])
        ->and($icons->get('package')?->notFound)->toBe([])
        ->and($icons->get('pkg')?->aliases)->toBe(['pkg' => ['parent' => 'package']])
        ->and($icons->get('pkg')?->icons)->toHaveKey('package')
        ->and($icons->get('pkg')?->notFound)->toBe([]);

    $set = RemoteFallbackConfig::fromConfig()->iconSet('lucide');

    expect((new CacheRepository)->getIcons($set, ['package', 'pkg'])->missing)->toBe([])
        ->and((new CacheRepository)->getIconSetInfoSummary($set)?->toArray())
        ->toBe(['prefix' => 'lucide', 'lastModified' => 1700000000, 'width' => 24, 'height' => 24]);

    expect(remoteIconSets()->find('lucide', ['package', 'pkg'], $notFound)->toArray())->toBe($icons->toArray());
    Http::assertSentCount(2);
});

it('rethrows the same exception for an unsafe prefix without any request', function () {
    $notFound = IconSetNotFoundException::forPrefix('../x');

    expect(thrownBy(fn () => remoteIconSets()->find('../x', ['package'], $notFound)))->toBe($notFound)
        ->and(thrownBy(fn () => remoteIconSets()->summary('../x', $notFound)))->toBe($notFound);

    Http::assertNothingSent();
});

it('rethrows for a prefix the hosts do not list, after one list request', function () {
    $notFound = IconSetNotFoundException::forPrefix('made-up');

    expect(thrownBy(fn () => remoteIconSets()->find('made-up', ['x'], $notFound)))->toBe($notFound)
        ->and(thrownBy(fn () => remoteIconSets()->find('made-up', ['x'], $notFound)))->toBe($notFound)
        ->and(thrownBy(fn () => remoteIconSets()->summary('made-up', $notFound)))->toBe($notFound);

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request->url() === 'https://one.test/collections');
});

it('serves cached icons during an outage', function () {
    $notFound = IconSetNotFoundException::forPrefix('lucide');
    remoteIconSets()->find('lucide', ['package', 'pkg'], $notFound);

    $this->collections = fn () => Http::response('', 503);
    $this->icons = fn () => Http::response('', 503);
    $this->travel(RemoteIconSets::PREFIX_LIST_LIFETIME + 1)->seconds();

    // Cached icons need neither the prefix list nor a host.
    $served = remoteIconSets()->find('lucide', ['package', 'pkg'], $notFound);
    expect($served->get('package'))->not->toBeNull()
        ->and($served->get('pkg'))->not->toBeNull();
    Http::assertSentCount(2);

    // A name that needs a host fails and marks the outage; the cached names keep serving.
    expect(thrownBy(fn () => remoteIconSets()->find('lucide', ['house'], $notFound)))->toBe($notFound)
        ->and(remoteMarkedUnavailable())->toBeTrue()
        ->and(remoteIconSets()->find('lucide', ['package', 'pkg'], $notFound)->get('package')?->notFound)->toBe([]);
});

it('keeps the last good list when a refresh fails', function () {
    $logs = capturePackageLogs();
    $notFound = IconSetNotFoundException::forPrefix('lucide');
    remoteIconSets()->find('lucide', ['package'], $notFound);

    $this->travel(RemoteIconSets::PREFIX_LIST_LIFETIME + 1)->seconds();
    $this->collections = fn () => Http::response('', 503);

    expect(remoteIconSets()->find('lucide', ['pkg'], $notFound)->get('pkg')?->icons)->toHaveKey('package')
        ->and(requestsTo('/collections'))->toBe(2)
        ->and(remoteMarkedUnavailable())->toBeFalse();

    $retained = (new CacheRepository)->getRemotePrefixList(RemoteFallbackConfig::fromConfig()->hostsToken());
    expect($retained)->toBeInstanceOf(RemotePrefixList::class)
        ->and($retained->prefixes)->toBe(['lucide'])
        ->and($retained->refreshAfter)->toBe(now()->getTimestamp() + 300);

    // A day has passed since the first fetch, so the second one logs the set again.
    expect(loggedLines($logs))->toBe([lucideLoadedLine(), unreachableLine(), lucideLoadedLine()]);

    // Within the outage window the old list is used without asking again.
    remoteIconSets()->find('lucide', ['orphan'], $notFound);
    expect(requestsTo('/collections'))->toBe(2)
        ->and(requestsTo('/lucide.json'))->toBe(3);

    $this->travel(301)->seconds();
    remoteIconSets()->find('lucide', ['house'], $notFound);

    expect(requestsTo('/collections'))->toBe(3)
        ->and(requestsTo('/lucide.json'))->toBe(4);
});

it('marks the hosts unavailable when every host fails and stops asking until it lifts', function () {
    $logs = capturePackageLogs();
    $notFound = IconSetNotFoundException::forPrefix('lucide');
    $this->icons = fn () => Http::response('', 503);

    expect(thrownBy(fn () => remoteIconSets()->find('lucide', ['package'], $notFound)))->toBe($notFound)
        ->and(remoteMarkedUnavailable())->toBeTrue();

    expect(loggedLines($logs))->toBe([unreachableLine()]);
    Http::assertSentCount(2);

    expect(thrownBy(fn () => remoteIconSets()->find('lucide', ['package'], $notFound)))->toBe($notFound)
        ->and(thrownBy(fn () => remoteIconSets()->summary('lucide', $notFound)))->toBe($notFound);
    Http::assertSentCount(2);

    $this->travel(301)->seconds();
    $this->icons = fn () => Http::response(lucideBody());

    expect(remoteIconSets()->find('lucide', ['package'], $notFound)->get('package')?->notFound)->toBe([])
        ->and(requestsTo('/lucide.json'))->toBe(2)
        ->and(requestsTo('/collections'))->toBe(1);
});

it('uses a 60 second outage window when misses are not cached', function () {
    config()->set('iconify-api.not_found_cache_ttl', 0);
    $notFound = IconSetNotFoundException::forPrefix('lucide');
    $this->icons = fn () => Http::response('', 503);

    expect(thrownBy(fn () => remoteIconSets()->find('lucide', ['package'], $notFound)))->toBe($notFound);

    $this->travel(59)->seconds();
    expect(thrownBy(fn () => remoteIconSets()->find('lucide', ['package'], $notFound)))->toBe($notFound)
        ->and(requestsTo('/lucide.json'))->toBe(1);

    $this->travel(2)->seconds();
    expect(thrownBy(fn () => remoteIconSets()->find('lucide', ['package'], $notFound)))->toBe($notFound)
        ->and(requestsTo('/lucide.json'))->toBe(2);
});

it('rethrows when a host says the set does not exist', function () {
    $notFound = IconSetNotFoundException::forPrefix('lucide');
    $this->icons = fn () => Http::response('404', 200);

    expect(thrownBy(fn () => remoteIconSets()->find('lucide', ['package'], $notFound)))->toBe($notFound)
        ->and(remoteMarkedUnavailable())->toBeFalse();

    // The answer is not cached: the prefix list already keeps made-up prefixes away.
    expect(thrownBy(fn () => remoteIconSets()->find('lucide', ['package'], $notFound)))->toBe($notFound)
        ->and(requestsTo('/lucide.json'))->toBe(2);
});

it('rethrows the not-found exception for a malformed body instead of crashing the finder', function () {
    $notFound = IconSetNotFoundException::forPrefix('lucide');
    $this->icons = fn () => Http::response(['icons' => ['package' => ['body' => '<g/>']], 'aliases' => ['pkg' => 'package']]);

    expect(thrownBy(fn () => remoteIconSets()->find('lucide', ['pkg'], $notFound)))->toBe($notFound)
        ->and(remoteMarkedUnavailable())->toBeTrue();
});

it('reports a remote alias with a missing parent as not found', function () {
    $icons = remoteIconSets()->find('lucide', ['package', 'orphan'], IconSetNotFoundException::forPrefix('lucide'));

    expect($icons->get('orphan')?->icons)->toBe([])
        ->and($icons->get('orphan')?->notFound)->toBe(['orphan'])
        ->and($icons->get('package')?->notFound)->toBe([]);
});

it('logs which set to install once a day, however many fetches it takes', function () {
    $logs = capturePackageLogs();
    $notFound = IconSetNotFoundException::forPrefix('lucide');

    remoteIconSets()->find('lucide', ['package'], $notFound);
    remoteIconSets()->find('lucide', ['pkg'], $notFound);

    expect(requestsTo('/lucide.json'))->toBe(2)
        ->and(loggedLines($logs))->toBe([lucideLoadedLine()]);

    $this->travel(86401)->seconds();
    app()->forgetScopedInstances();
    remoteIconSets()->find('lucide', ['nope'], $notFound);

    expect(requestsTo('/lucide.json'))->toBe(3)
        ->and(loggedLines($logs))->toBe([lucideLoadedLine(), lucideLoadedLine()]);
});

it('logs an outage again once the outage window passes', function () {
    $logs = capturePackageLogs();
    $notFound = IconSetNotFoundException::forPrefix('lucide');
    $this->icons = fn () => Http::response('', 503);

    expect(thrownBy(fn () => remoteIconSets()->find('lucide', ['package'], $notFound)))->toBe($notFound)
        ->and(loggedLines($logs))->toBe([unreachableLine()]);

    $this->travel(301)->seconds();

    expect(thrownBy(fn () => remoteIconSets()->find('lucide', ['package'], $notFound)))->toBe($notFound)
        ->and(loggedLines($logs))->toBe([unreachableLine(), unreachableLine()]);
});

it('logs one outage line when the list refresh and the fetch both fail', function () {
    $logs = capturePackageLogs();
    $notFound = IconSetNotFoundException::forPrefix('lucide');
    remoteIconSets()->find('lucide', ['package'], $notFound);

    $this->travel(RemoteIconSets::PREFIX_LIST_LIFETIME + 1)->seconds();
    app()->forgetScopedInstances();
    $this->collections = fn () => Http::response('', 503);
    $this->icons = fn () => Http::response('', 503);

    expect(thrownBy(fn () => remoteIconSets()->find('lucide', ['pkg'], $notFound)))->toBe($notFound)
        ->and(requestsTo('/collections'))->toBe(2)
        ->and(requestsTo('/lucide.json'))->toBe(2)
        ->and(loggedLines($logs))->toBe([lucideLoadedLine(), unreachableLine()]);
});

it('logs an outage once when a request in flight missed the outage marker', function () {
    $logs = capturePackageLogs();
    $notFound = IconSetNotFoundException::forPrefix('lucide');
    $this->icons = fn () => Http::response('', 503);
    expect(thrownBy(fn () => remoteIconSets()->find('lucide', ['package'], $notFound)))->toBe($notFound);

    // A request that checked the marker before the first one wrote it still asks the hosts.
    foreach (cachedKeys() as $key) {
        if (str_ends_with($key, ':unavailable')) {
            Cache::store('array')->forget($key);
        }
    }
    app()->forgetScopedInstances();

    expect(thrownBy(fn () => remoteIconSets()->find('lucide', ['package'], $notFound)))->toBe($notFound)
        ->and(requestsTo('/lucide.json'))->toBe(2)
        ->and(loggedLines($logs))->toBe([unreachableLine()]);
});

it('logs nothing from the remote fallback while log_channel is null', function () {
    $lines = listenForAnyLogLine();
    $notFound = IconSetNotFoundException::forPrefix('lucide');

    remoteIconSets()->find('lucide', ['package'], $notFound);
    $this->icons = fn () => Http::response('', 503);
    remoteIconSets()->find('lucide', ['package', 'pkg'], $notFound);

    expect(requestsTo('/lucide.json'))->toBe(2)
        ->and($lines)->toHaveCount(0);
});

it('fetches a new list and ignores old icons when the hosts change', function () {
    $notFound = IconSetNotFoundException::forPrefix('lucide');
    remoteIconSets()->find('lucide', ['package'], $notFound);

    config()->set('iconify-api.remote_fallback.hosts', ['https://two.test']);
    $this->icons = fn () => Http::response([...lucideBody(), 'icons' => ['package' => ['body' => '<path d="M2 2"/>']]]);
    fakeRemoteHost('two.test');

    expect(remoteIconSets()->find('lucide', ['package'], $notFound)->get('package')?->icons['package']['body'])
        ->toBe('<path d="M2 2"/>');

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request) => $request->url() === 'https://two.test/collections');
    Http::assertSent(fn (Request $request) => $request->url() === 'https://two.test/lucide.json?icons=package');
});

it('still works when found icons are not cached', function () {
    config()->set('iconify-api.found_cache_ttl', 0);
    $notFound = IconSetNotFoundException::forPrefix('lucide');

    expect(remoteIconSets()->find('lucide', ['package'], $notFound)->get('package')?->notFound)->toBe([])
        ->and(remoteIconSets()->find('lucide', ['package'], $notFound)->get('package')?->notFound)->toBe([])
        ->and(requestsTo('/lucide.json'))->toBe(2)
        ->and(requestsTo('/collections'))->toBe(1);
});

it('caches a missing name for the miss ttl', function () {
    $notFound = IconSetNotFoundException::forPrefix('lucide');

    expect(remoteIconSets()->find('lucide', ['nope'], $notFound)->get('nope')?->notFound)->toBe(['nope'])
        ->and(remoteIconSets()->find('lucide', ['nope'], $notFound)->get('nope')?->notFound)->toBe(['nope'])
        ->and(requestsTo('/lucide.json'))->toBe(1);

    $this->travel(301)->seconds();

    expect(remoteIconSets()->find('lucide', ['nope'], $notFound)->get('nope')?->notFound)->toBe(['nope'])
        ->and(requestsTo('/lucide.json'))->toBe(2);
});

it('treats an unsafe remote body as not found when reject_unsafe_bodies is on', function () {
    $logs = capturePackageLogs();
    config()->set('iconify-api.reject_unsafe_bodies', true);
    $unsafe = ['package' => ['body' => '<script>alert(1)</script>']];
    $this->icons = fn () => Http::response([...lucideBody(), 'icons' => $unsafe]);

    $icons = remoteIconSets()->find('lucide', ['package'], IconSetNotFoundException::forPrefix('lucide'));

    expect($icons->get('package')?->icons)->toBe([])
        ->and($icons->get('package')?->notFound)->toBe(['package']);
    expect(loggedLines($logs))->toBe([
        lucideLoadedLine(),
        ['warning', 'Skipped an icon whose body failed IconBody::isSafe().', ['prefix' => 'lucide', 'icon' => 'package']],
    ]);
});

it('refreshes the list after a day and picks up a new prefix', function () {
    $tabler = ['prefix' => 'tabler', 'icons' => ['home' => ['body' => '<g/>']]];
    Http::fake(['one.test/tabler.json*' => Http::response($tabler)]);
    $notFound = IconSetNotFoundException::forPrefix('tabler');
    remoteIconSets()->find('lucide', ['package'], IconSetNotFoundException::forPrefix('lucide'));

    $this->collections = fn () => Http::response(['lucide' => [], 'tabler' => []]);

    expect(thrownBy(fn () => remoteIconSets()->find('tabler', ['home'], $notFound)))->toBe($notFound)
        ->and(requestsTo('/collections'))->toBe(1);

    $this->travel(RemoteIconSets::PREFIX_LIST_LIFETIME + 1)->seconds();

    expect(remoteIconSets()->find('tabler', ['home'], $notFound)->get('home')?->icons)->toBe(['home' => ['body' => '<g/>']])
        ->and(requestsTo('/collections'))->toBe(2);
});

it('rethrows without an icon request when no list was ever fetched and the hosts are down', function () {
    $logs = capturePackageLogs();
    $notFound = IconSetNotFoundException::forPrefix('lucide');
    $this->collections = fn () => Http::response('', 503);

    expect(thrownBy(fn () => remoteIconSets()->find('lucide', ['package'], $notFound)))->toBe($notFound)
        ->and(remoteMarkedUnavailable())->toBeTrue()
        ->and(requestsTo('/lucide.json'))->toBe(0);

    expect(loggedLines($logs))->toBe([unreachableLine()]);

    // The marker stops the next lookup from asking for the list again.
    expect(thrownBy(fn () => remoteIconSets()->find('lucide', ['package'], $notFound)))->toBe($notFound);
    Http::assertSentCount(1);
});

it('builds the summary from the root-only request on a cache miss', function () {
    $notFound = IconSetNotFoundException::forPrefix('lucide');

    expect(remoteIconSets()->summary('lucide', $notFound)->toArray())
        ->toBe(['prefix' => 'lucide', 'lastModified' => 1700000000, 'width' => 24, 'height' => 24]);
    Http::assertSent(fn (Request $request) => $request->url() === 'https://one.test/lucide.json?icons=');

    expect(remoteIconSets()->summary('lucide', $notFound)->width)->toBe(24);
    Http::assertSentCount(2);
});

it('serves and caches an icon whose name is a number', function () {
    $notFound = IconSetNotFoundException::forPrefix('lucide');
    $numbered = ['24' => ['body' => '<g/>'], 'package' => ['body' => '<g/>']];
    $this->icons = fn () => Http::response([...lucideBody(), 'icons' => $numbered]);
    remoteIconSets()->find('lucide', ['package'], $notFound);

    $icons = remoteIconSets()->find('lucide', ['package', '24'], $notFound);

    expect(array_map('strval', array_keys($icons->toArray())))->toBe(['package', '24'])
        ->and($icons->get('24')?->icons)->toBe(['24' => ['body' => '<g/>']])
        ->and(remoteIconSets()->find('lucide', ['24'], $notFound)->toArray())->toBe(['24' => $icons->get('24')?->toArray()])
        ->and(requestsTo('/lucide.json'))->toBe(2);
});

it('lists an uncached name as not found beside a cached one when every host fails', function () {
    $logs = capturePackageLogs();
    $notFound = IconSetNotFoundException::forPrefix('lucide');
    remoteIconSets()->find('lucide', ['package'], $notFound);
    $this->icons = fn () => Http::response('', 503);

    $icons = remoteIconSets()->find('lucide', ['package', 'pkg'], $notFound);

    expect($icons->get('package')?->icons)->toHaveKey('package')
        ->and($icons->get('pkg'))->toEqual(IconEntry::missing('pkg'))
        ->and(remoteMarkedUnavailable())->toBeTrue()
        ->and((new CacheRepository)->getIcons(RemoteFallbackConfig::fromConfig()->iconSet('lucide'), ['pkg'])->found->count())
        ->toBe(0);
    expect(loggedLines($logs))->toBe([lucideLoadedLine(), unreachableLine()]);

    // While the marker is set, the same batch answers the same way without a request.
    expect(remoteIconSets()->find('lucide', ['package', 'pkg'], $notFound)->toArray())->toBe($icons->toArray())
        ->and(requestsTo('/lucide.json'))->toBe(2);
});

it('fetches the uncached name of a mixed batch once the outage lifts', function () {
    $notFound = IconSetNotFoundException::forPrefix('lucide');
    remoteIconSets()->find('lucide', ['package'], $notFound);
    $this->icons = fn () => Http::response('', 503);
    remoteIconSets()->find('lucide', ['package', 'pkg'], $notFound);

    $this->travel(301)->seconds();
    $this->icons = fn () => Http::response(lucideBody());

    expect(remoteIconSets()->find('lucide', ['package', 'pkg'], $notFound)->get('pkg')?->icons)->toHaveKey('package')
        ->and(requestsTo('/lucide.json'))->toBe(3);
});

it('lists an uncached name as not found beside a cached one when the list drops the prefix', function () {
    $notFound = IconSetNotFoundException::forPrefix('lucide');
    remoteIconSets()->find('lucide', ['package'], $notFound);

    $this->travel(RemoteIconSets::PREFIX_LIST_LIFETIME + 1)->seconds();
    $this->collections = fn () => Http::response(['tabler' => []]);

    $icons = remoteIconSets()->find('lucide', ['package', 'pkg'], $notFound);

    expect($icons->get('package')?->icons)->toHaveKey('package')
        ->and($icons->get('pkg')?->notFound)->toBe(['pkg'])
        ->and(requestsTo('/collections'))->toBe(2)
        ->and(requestsTo('/lucide.json'))->toBe(1);
});

it('lists an uncached name as not found beside a cached one when the host says the set is missing', function () {
    $notFound = IconSetNotFoundException::forPrefix('lucide');
    remoteIconSets()->find('lucide', ['package'], $notFound);
    $this->icons = fn () => Http::response('404', 200);

    $icons = remoteIconSets()->find('lucide', ['package', 'pkg'], $notFound);

    expect($icons->get('package')?->icons)->toHaveKey('package')
        ->and($icons->get('pkg')?->notFound)->toBe(['pkg'])
        ->and(remoteMarkedUnavailable())->toBeFalse();

    // Not cached as missing: the next call asks the host again.
    remoteIconSets()->find('lucide', ['package', 'pkg'], $notFound);
    expect(requestsTo('/lucide.json'))->toBe(3);
});

it('builds the summary from the icons fetch of the same instance when found icons are not cached', function () {
    $logs = capturePackageLogs();
    config()->set('iconify-api.found_cache_ttl', 0);
    $notFound = IconSetNotFoundException::forPrefix('lucide');
    $remote = remoteIconSets();

    $remote->find('lucide', ['package'], $notFound);

    expect($remote->summary('lucide', $notFound)->toArray())
        ->toBe(['prefix' => 'lucide', 'lastModified' => 1700000000, 'width' => 24, 'height' => 24])
        ->and(requestsTo('/lucide.json'))->toBe(1)
        ->and(loggedLines($logs))->toBe([lucideLoadedLine()]);
});

it('reads a name too long for a url as not found without sending it', function () {
    $notFound = IconSetNotFoundException::forPrefix('lucide');
    $long = str_repeat('a', 600);

    $icons = remoteIconSets()->find('lucide', ['package', $long], $notFound);

    expect($icons->get('package')?->icons)->toHaveKey('package')
        ->and($icons->get($long)?->notFound)->toBe([$long])
        ->and(collect(Http::recorded())->every(fn (array $pair) => strlen($pair[0]->url()) <= RemoteIconSetClient::MAX_URL_BYTES))->toBeTrue();
});

it('does not repeat a slow failed list refresh when the outage window is shorter than the refresh', function () {
    config()->set('iconify-api.not_found_cache_ttl', 1);
    $notFound = IconSetNotFoundException::forPrefix('lucide');
    remoteIconSets()->find('lucide', ['package'], $notFound);

    $this->travel(RemoteIconSets::PREFIX_LIST_LIFETIME + 1)->seconds();
    $this->collections = function () {
        $this->travel(5)->seconds();

        return Http::response('', 503);
    };
    remoteIconSets()->find('lucide', ['pkg'], $notFound);
    expect(requestsTo('/collections'))->toBe(2);

    remoteIconSets()->find('lucide', ['orphan'], $notFound);

    expect(requestsTo('/collections'))->toBe(2);
});

it('rebuilds the summary from the cached icons served in this request when the summary is gone during an outage', function () {
    $notFound = IconSetNotFoundException::forPrefix('lucide');
    remoteIconSets()->find('lucide', ['package'], $notFound);
    $summaryKey = collect(cachedKeys())->first(fn (string $key) => str_contains($key, ':meta:summary'));
    Cache::store('array')->forget($summaryKey);
    $this->icons = fn () => Http::response('', 503);
    $this->collections = fn () => Http::response('', 503);
    $this->travel(RemoteIconSets::PREFIX_LIST_LIFETIME + 1)->seconds();

    $remote = remoteIconSets();
    $remote->find('lucide', ['package'], $notFound);

    expect($remote->summary('lucide', $notFound)->toArray())->toBe(['prefix' => 'lucide', 'width' => 24, 'height' => 24]);
});

it('still rethrows from summary when nothing was served from the cache and the hosts are down', function () {
    $notFound = IconSetNotFoundException::forPrefix('lucide');
    $this->collections = fn () => Http::response('', 503);

    expect(thrownBy(fn () => remoteIconSets()->summary('lucide', $notFound)))->toBe($notFound);
});
