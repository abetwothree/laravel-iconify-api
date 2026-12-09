<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\Data\RemoteIconSetResponse;
use AbeTwoThree\LaravelIconifyApi\IconSets\Remote\RemoteFallbackConfig;
use AbeTwoThree\LaravelIconifyApi\IconSets\Remote\RemoteHostsUnavailableException;
use AbeTwoThree\LaravelIconifyApi\IconSets\Remote\RemoteIconSetClient;
use AbeTwoThree\LaravelIconifyApi\IconSets\Remote\RemoteResponseTooLargeException;
use GuzzleHttp\Exception\RequestException as GuzzleRequestException;
use GuzzleHttp\Psr7\Request as PsrRequest;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->client = new RemoteIconSetClient(new RemoteFallbackConfig(true, ['https://one.test', 'https://two.test'], 2.0));
});

it('fetches icons from the first host', function () {
    Http::fake(['one.test/*' => Http::response(['prefix' => 'mdi', 'width' => 24, 'icons' => ['home' => ['body' => '<g/>']], 'aliases' => []])]);

    $result = $this->client->icons('mdi', ['home', 'a b', 'x+y']);

    expect($result->host)->toBe('https://one.test')
        ->and($result->data['icons'])->toHaveKey('home');
    Http::assertSent(fn (Request $r) => $r->url() === 'https://one.test/mdi.json?icons=home%2Ca+b%2Cx%2By'
        && $r->header('User-Agent') === ['laravel-iconify-api']);
});

it('moves to the next host on a failure', function (Closure $first) {
    Http::fake(['one.test/*' => $first(), 'two.test/*' => Http::response(['icons' => [], 'aliases' => []])]);

    expect($this->client->icons('mdi', ['home'])->host)->toBe('https://two.test');
})->with([
    'server error' => fn () => fn () => Http::response('', 500),
    'connection failure' => fn () => fn () => Http::failedConnection(),
    'timeout' => fn () => fn () => Http::failedConnection('cURL error 28: Operation timed out'),
    'laravel request exception' => fn () => fn () => throw new RequestException(new Response(new PsrResponse(503, [], 'SECRET-BODY'))),
    'guzzle request exception' => fn () => fn () => throw new GuzzleRequestException('cURL error 56: Connection reset by peer', new PsrRequest('GET', 'https://one.test/mdi.json')),
    'redirect' => fn () => fn () => Http::response('', 302, ['Location' => 'https://elsewhere.test/mdi.json']),
    'html page' => fn () => fn () => Http::response('<html>portal</html>', 200),
    'wrong shape' => fn () => fn () => Http::response(['icons' => 'x'], 200),
    'not_found not an array' => fn () => fn () => Http::response(['icons' => [], 'aliases' => [], 'not_found' => 'x'], 200),
    'aliases not an array' => fn () => fn () => Http::response(['icons' => [], 'aliases' => 'x'], 200),
    'too large' => fn () => fn () => Http::response('{"icons":{},"aliases":{}}'.str_repeat(' ', RemoteIconSetClient::MAX_RESPONSE_BYTES), 200),
]);

it('sends guards that stop a transfer once the response passes the byte limit', function () {
    $options = [];
    Http::fake(['one.test/*' => function (Request $request, array $sent) use (&$options) {
        $options = $sent;

        return Http::response(['icons' => [], 'aliases' => []]);
    }]);
    $limit = RemoteIconSetClient::MAX_RESPONSE_BYTES;

    $this->client->icons('mdi', ['home']);

    expect($options['on_headers'](new PsrResponse(200)))->toBeNull()
        ->and($options['on_headers'](new PsrResponse(200, ['Content-Length' => (string) $limit])))->toBeNull()
        ->and(fn () => $options['on_headers'](new PsrResponse(200, ['Content-Length' => (string) ($limit + 1)])))->toThrow(RemoteResponseTooLargeException::class)
        ->and($options['progress'](0, $limit))->toBeNull()
        ->and(fn () => $options['progress'](0, $limit + 1))->toThrow(RemoteResponseTooLargeException::class);
});

it('moves to the next host when a guard stops the transfer', function (Closure $first) {
    Http::fake(['one.test/*' => $first(), 'two.test/*' => Http::response(['icons' => [], 'aliases' => []])]);

    expect($this->client->icons('mdi', ['home'])->host)->toBe('https://two.test');
})->with([
    'wrapped, as laravel rethrows it from guzzle 8' => fn () => fn () => throw new ConnectionException(
        'An error was encountered during the progress event',
        0,
        RemoteResponseTooLargeException::overLimit(RemoteIconSetClient::MAX_RESPONSE_BYTES),
    ),
    'unwrapped, as guzzle 7 rethrows it from a progress callback' => fn () => fn () => throw RemoteResponseTooLargeException::overLimit(RemoteIconSetClient::MAX_RESPONSE_BYTES),
]);

it('names the byte limit, not the transport event, when a guard stops every host', function () {
    Http::fake(['*' => fn () => throw new ConnectionException(
        'An error was encountered during the on_headers event',
        0,
        RemoteResponseTooLargeException::overLimit(RemoteIconSetClient::MAX_RESPONSE_BYTES),
    )]);

    expect(thrownBy(fn () => $this->client->icons('mdi', ['home']))->getMessage())
        ->toBe('Every remote icon host failed. Last error: response body over 5242880 bytes from https://two.test');
});

it('reads an oversized body only one byte past the limit', function () {
    Http::fake([
        'one.test/*' => Http::response(str_repeat(' ', RemoteIconSetClient::MAX_RESPONSE_BYTES * 2)),
        'two.test/*' => Http::response(['icons' => [], 'aliases' => []]),
    ]);

    expect($this->client->icons('mdi', ['home'])->host)->toBe('https://two.test')
        ->and(Http::recorded()[0][1]->toPsrResponse()->getBody()->tell())->toBe(RemoteIconSetClient::MAX_RESPONSE_BYTES + 1);
});

it('still reads a body that a response listener has already read', function () {
    Event::listen(ResponseReceived::class, fn (ResponseReceived $event) => $event->response->body());
    Http::fake(['one.test/*' => Http::response(['icons' => ['home' => ['body' => '<g/>']], 'aliases' => []])]);

    expect($this->client->icons('mdi', ['home'])->data['icons'])->toHaveKey('home');
});

it('accepts a body exactly at the byte limit', function () {
    $body = '{"icons":{},"aliases":{}}';
    Http::fake(['one.test/*' => Http::response($body.str_repeat(' ', RemoteIconSetClient::MAX_RESPONSE_BYTES - strlen($body)))]);

    expect($this->client->icons('mdi', ['home'])->host)->toBe('https://one.test');
});

it('treats a body whose icons or aliases would crash the finder as a failed host', function (array $body) {
    Http::fake(['one.test/*' => Http::response($body), 'two.test/*' => Http::response(['icons' => [], 'aliases' => []])]);

    expect($this->client->icons('mdi', ['home'])->host)->toBe('https://two.test');
})->with([
    'icon is a string' => [['icons' => ['home' => 'x'], 'aliases' => []]],
    'icon is null' => [['icons' => ['home' => null], 'aliases' => []]],
    'alias is a string' => [['icons' => [], 'aliases' => ['b' => 'home']]],
    'alias is null' => [['icons' => [], 'aliases' => ['b' => null]]],
    'alias has no parent' => [['icons' => [], 'aliases' => ['b' => ['width' => 1]]]],
    'alias parent is an int' => [['icons' => [], 'aliases' => ['b' => ['parent' => 5]]]],
    'alias parent is an array' => [['icons' => [], 'aliases' => ['b' => ['parent' => ['x']]]]],
    'alias parent is null' => [['icons' => [], 'aliases' => ['b' => ['parent' => null]]]],
    'not_found holds a non-string' => [['icons' => [], 'aliases' => [], 'not_found' => [5]]],
    'not_found is keyed' => [['icons' => [], 'aliases' => [], 'not_found' => ['a' => 'home']]],
]);

it('treats a body that names another prefix as a failed host', function (mixed $prefix) {
    Http::fake([
        'one.test/*' => Http::response(['prefix' => $prefix, 'icons' => ['home' => ['body' => '<g/>']], 'aliases' => []]),
        'two.test/*' => Http::response(['prefix' => 'lucide', 'icons' => [], 'aliases' => []]),
    ]);

    expect($this->client->icons('lucide', ['home'])->host)->toBe('https://two.test');
})->with([
    'another set' => ['mdi'],
    'null' => [null],
    'an int' => [5],
]);

it('reads a response with no aliases key as empty aliases', function () {
    Http::fake(['one.test/*' => Http::response('{"prefix":"mdi","icons":{}}', 200)]);

    $result = $this->client->icons('mdi', ['home']);

    expect($result)->toBeInstanceOf(RemoteIconSetResponse::class)
        ->and($result->host)->toBe('https://one.test')
        ->and($result->data)->toBe(['prefix' => 'mdi', 'icons' => [], 'aliases' => []]);
});

it('stops when a host says the set does not exist', function (Closure $answer) {
    Http::fake(['one.test/*' => $answer(), 'two.test/*' => Http::response(['icons' => [], 'aliases' => []])]);

    expect($this->client->icons('nope', ['x']))->toBeNull();
    Http::assertSentCount(1);
})->with(['http 404' => fn () => fn () => Http::response('', 404), 'body 404' => fn () => fn () => Http::response('404', 200)]);

it('throws when every host fails', function () {
    Http::fake(['*' => Http::response('<secret body>', 503)]);

    try {
        $this->client->icons('mdi', ['home']);
        $this->fail('Expected an exception.');
    } catch (RemoteHostsUnavailableException $e) {
        expect($e->hosts)->toBe(['https://one.test', 'https://two.test'])
            ->and($e->getMessage())->toBe('Every remote icon host failed. Last error: HTTP 503 from https://two.test')
            ->and($e->getMessage())->not->toContain('secret');
    }
});

it('keeps response bodies out of the message when every host throws a request exception', function () {
    Http::fake(['*' => fn () => throw new RequestException(new Response(new PsrResponse(503, [], 'SECRET-BODY')))]);

    $e = thrownBy(fn () => $this->client->icons('mdi', ['home']));

    expect($e)->toBeInstanceOf(RemoteHostsUnavailableException::class)
        ->and($e->getMessage())->toBe('Every remote icon host failed. Last error: HTTP 503 from https://two.test')
        ->and($e->getMessage())->not->toContain('SECRET-BODY');
});

it('names an unusable 200 response in the failure message', function () {
    Http::fake(['*' => Http::response('<html>portal</html>', 200)]);

    expect(thrownBy(fn () => $this->client->icons('mdi', ['home']))->getMessage())
        ->toBe('Every remote icon host failed. Last error: unusable HTTP 200 response from https://two.test');
});

it('splits a long batch so each url stays within the limit', function () {
    Http::fake(['one.test/*' => fn (Request $r) => Http::response(['icons' => [], 'aliases' => [], 'not_found' => explode(',', $r['icons'])])]);
    $names = array_map(fn ($i) => 'icon-name-'.$i, range(1, 80));

    $result = $this->client->icons('mdi', $names);

    expect($result->data['not_found'])->toHaveCount(80)
        ->and(count(Http::recorded()))->toBeGreaterThan(1)
        ->and(collect(Http::recorded())->every(fn (array $pair) => strlen($pair[0]->url()) <= RemoteIconSetClient::MAX_URL_BYTES))->toBeTrue();
});

it('never sends a name too long to fit a url alone, and fetches the rest', function () {
    Http::fake(['one.test/*' => Http::response(['icons' => ['home' => ['body' => '<g/>']], 'aliases' => []])]);

    $result = $this->client->icons('mdi', ['home', str_repeat('a', 600), 'star']);

    expect($result->data['icons'])->toHaveKey('home')
        ->and(collect(Http::recorded())->every(fn (array $pair) => strlen($pair[0]->url()) <= RemoteIconSetClient::MAX_URL_BYTES))->toBeTrue()
        ->and(requestsTo('home%2Cstar'))->toBe(1);
});

it('asks for the root only when every name is too long, never reporting the set missing', function () {
    Http::fake(['one.test/*' => Http::response(['prefix' => 'mdi', 'width' => 24, 'icons' => [], 'aliases' => []])]);

    $result = $this->client->icons('mdi', [str_repeat('a', 600)]);

    expect($result)->not->toBeNull()
        ->and($result->data['width'])->toBe(24)
        ->and(count(Http::recorded()))->toBe(1)
        ->and(collect(Http::recorded())->every(fn (array $pair) => strlen($pair[0]->url()) <= RemoteIconSetClient::MAX_URL_BYTES))->toBeTrue();
    Http::assertSent(fn (Request $r) => $r->url() === 'https://one.test/mdi.json?icons=');
});

it('builds urls from hosts with a trailing slash or a path', function () {
    $client = new RemoteIconSetClient(new RemoteFallbackConfig(true, ['https://api.test/', 'https://self.test/iconify'], 2.0));
    Http::fake(['api.test/*' => Http::response('', 500), 'self.test/*' => Http::response(['icons' => [], 'aliases' => []])]);

    $client->icons('mdi', ['home']);

    Http::assertSent(fn (Request $r) => $r->url() === 'https://api.test/mdi.json?icons=home');
    Http::assertSent(fn (Request $r) => $r->url() === 'https://self.test/iconify/mdi.json?icons=home');
});

it('lists only safe prefixes from the collections endpoint', function () {
    Http::fake(['one.test/collections' => Http::response(['mdi' => [], 'lucide' => [], '../x' => [], 'a:b' => []])]);

    expect($this->client->prefixes())->toBe(['mdi', 'lucide']);
});

it('keeps the real prefixes when the collections body has a stray non-array key', function () {
    Http::fake(['one.test/collections' => Http::response(['$schema' => 'x', 'mdi' => [], 'lucide' => []])]);

    expect($this->client->prefixes())->toBe(['mdi', 'lucide']);
});

it('asks for the root only when no names are given', function () {
    Http::fake(['one.test/*' => Http::response(['prefix' => 'mdi', 'width' => 24, 'icons' => [], 'aliases' => []])]);

    $this->client->icons('mdi', []);

    Http::assertSent(fn (Request $r) => $r->url() === 'https://one.test/mdi.json?icons=');
});

it('moves to the next host when the collections endpoint fails', function (Closure $first) {
    Http::fake(['one.test/*' => $first(), 'two.test/collections' => Http::response(['mdi' => []])]);

    expect($this->client->prefixes())->toBe(['mdi']);
})->with([
    'http 404' => fn () => fn () => Http::response('', 404),
    'body 404' => fn () => fn () => Http::response('404', 200),
    'server error' => fn () => fn () => Http::response('', 500),
    'json list' => fn () => fn () => Http::response(['mdi'], 200),
    'empty object' => fn () => fn () => Http::response('{}', 200),
    'empty array' => fn () => fn () => Http::response('[]', 200),
    'only non-array values' => fn () => fn () => Http::response(['$schema' => 'x', 'count' => 3], 200),
    'error object' => fn () => fn () => Http::response(['error' => 'nope'], 200),
    'html page' => fn () => fn () => Http::response('<html></html>', 200),
]);

it('throws when every host answers 404 for the collections endpoint', function () {
    Http::fake(['*' => Http::response('', 404)]);

    expect(fn () => $this->client->prefixes())->toThrow(RemoteHostsUnavailableException::class, 'HTTP 404 from https://two.test');
});

it('keeps numeric icon and alias names when merging batches', function () {
    Http::fake(['one.test/*' => function (Request $r) {
        $first = str_starts_with($r['icons'], 'icon-name-1,');

        return Http::response($first
            ? ['icons' => ['0' => ['body' => 'a'], '5' => ['body' => 'b'], 'home' => ['body' => 'c']], 'aliases' => ['3' => ['parent' => '0']]]
            : ['icons' => ['7' => ['body' => 'd']], 'aliases' => ['9' => ['parent' => '7']]]);
    }]);
    $names = array_map(fn ($i) => 'icon-name-'.$i, range(1, 80));

    $data = $this->client->icons('mdi', $names)->data;

    expect(array_keys($data['icons']))->toBe([0, 5, 'home', 7])
        ->and(array_keys($data['aliases']))->toBe([3, 9]);
});

it('starts later batches at the host that answered the previous one', function () {
    Http::fake([
        'one.test/*' => Http::response('', 500),
        'two.test/*' => Http::response(['icons' => [], 'aliases' => []]),
    ]);
    $names = array_map(fn ($i) => 'icon-name-'.$i, range(1, 80));

    $result = $this->client->icons('mdi', $names);

    $hosts = collect(Http::recorded())->map(fn (array $pair) => $pair[0]->toPsrRequest()->getUri()->getHost());
    expect($result->host)->toBe('https://two.test')
        ->and($hosts->first())->toBe('one.test')
        ->and($hosts->filter(fn (string $h) => $h === 'one.test')->count())->toBe(1)
        ->and($hosts->count())->toBeGreaterThan(2);
});
