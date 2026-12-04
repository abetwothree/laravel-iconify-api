<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\Data\IconEntry;

it('writes today\'s cache shape, leaving out null defaults and an empty not_found', function () {
    expect((new IconEntry(['a' => ['body' => '<path/>']], [], ['width' => 24]))->toArray())
        ->toBe(['icons' => ['a' => ['body' => '<path/>']], 'aliases' => [], 'defaults' => ['width' => 24]])
        ->and(IconEntry::missing('x')->toArray())->toBe(['icons' => [], 'aliases' => [], 'not_found' => ['x']])
        ->and(IconEntry::missing('x', [])->toArray())
        ->toBe(['icons' => [], 'aliases' => [], 'defaults' => [], 'not_found' => ['x']]);
});

it('reads back every entry shape today\'s code writes', function (array $stored) {
    expect(IconEntry::fromArray($stored)?->toArray())->toBe($stored);
})->with([
    'found' => [['icons' => ['a' => ['body' => '<path/>']], 'aliases' => [], 'defaults' => ['height' => 24]]],
    'miss with defaults' => [['icons' => [], 'aliases' => [], 'defaults' => [], 'not_found' => ['x']]],
    'miss without defaults' => [['icons' => [], 'aliases' => [], 'not_found' => ['x']]],
]);

it('reads a malformed entry as null', function (mixed $stored) {
    expect(IconEntry::fromArray($stored))->toBeNull();
})->with([
    'not an array' => ['x'],
    'icons missing' => [['aliases' => []]],
    'aliases not an array' => [['icons' => [], 'aliases' => 'x']],
    'defaults not an array' => [['icons' => [], 'aliases' => [], 'defaults' => 5]],
    'not_found not a list of strings' => [['icons' => [], 'aliases' => [], 'not_found' => [1]]],
    'an icon that is not an array' => [['icons' => ['home' => 'broken'], 'aliases' => []]],
    'an icon that is false' => [['icons' => ['home' => false], 'aliases' => []]],
    'an alias that is not an array' => [['icons' => [], 'aliases' => ['a' => 'home']]],
    'an alias without a string parent' => [['icons' => [], 'aliases' => ['a' => ['parent' => 5]]]],
]);

it('reads null defaults and a missing not_found as absent', function () {
    $entry = IconEntry::fromArray(['icons' => [], 'aliases' => [], 'defaults' => null]);

    expect($entry?->defaults)->toBeNull()
        ->and($entry?->notFound)->toBe([])
        ->and($entry?->isFound())->toBeTrue()
        ->and(IconEntry::missing('x')->isFound())->toBeFalse();
});

it('serialises to json as its array form', function () {
    $entry = IconEntry::missing('x');

    expect(json_encode($entry))->toBe(json_encode($entry->toArray()));
});
