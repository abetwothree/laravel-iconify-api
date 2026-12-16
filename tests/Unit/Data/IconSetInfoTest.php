<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\Data\IconSetInfo;

it('keeps every info key in place and appends a missing prefix last', function () {
    expect((new IconSetInfo('x', ['name' => 'X', 'displayHeight' => 18]))->toArray())
        ->toBe(['name' => 'X', 'displayHeight' => 18, 'prefix' => 'x'])
        ->and((new IconSetInfo('x', ['prefix' => 5, 'name' => 'X']))->toArray())
        ->toBe(['prefix' => 'x', 'name' => 'X']);
});

it('reads back a stored info in today\'s shape and keeps its key order', function () {
    $stored = ['name' => 'X', 'prefix' => 'x', 'displayHeight' => 18, 'samples' => ['a']];

    expect(IconSetInfo::fromArray($stored)?->toArray())->toBe($stored);
});

it('reads a malformed info as null', function (mixed $stored) {
    expect(IconSetInfo::fromArray($stored))->toBeNull();
})->with([
    'not an array' => ['x'],
    'no prefix' => [['name' => 'X']],
    'prefix not a string' => [['prefix' => 5]],
]);

it('serialises to json as its array form', function () {
    expect(json_encode(new IconSetInfo('x', ['name' => 'X'])))->toBe('{"name":"X","prefix":"x"}');
});
