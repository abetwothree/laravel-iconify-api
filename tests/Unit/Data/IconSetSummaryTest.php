<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\Data\IconSetSummary;
use AbeTwoThree\LaravelIconifyApi\Icons\IconSetInfoSummaryFinder;

it('writes the summary keys in today\'s order and leaves out nulls', function () {
    expect((new IconSetSummary('x', provider: 'p', width: 24, lastModified: 5))->toArray())
        ->toBe(['prefix' => 'x', 'lastModified' => 5, 'width' => 24, 'provider' => 'p']);
});

it('reads back a summary in today\'s cached shape and rejects a malformed one', function () {
    $stored = ['prefix' => 'x', 'lastModified' => 1, 'left' => -2, 'top' => '0', 'width' => 24.5, 'height' => 24];

    expect(IconSetSummary::fromArray($stored)?->toArray())->toBe($stored)
        ->and(IconSetSummary::fromArray(['width' => 24]))->toBeNull()
        ->and(IconSetSummary::fromArray(['prefix' => 'x', 'width' => [24]]))->toBeNull();
});

it('reads a malformed summary as null', function (mixed $stored) {
    expect(IconSetSummary::fromArray($stored))->toBeNull();
})->with([
    'not an array' => ['x'],
    'prefix not a string' => [['prefix' => 5]],
    'width a bool' => [['prefix' => 'x', 'width' => true]],
    'lastModified a list' => [['prefix' => 'x', 'lastModified' => [1]]],
    'provider a number' => [['prefix' => 'x', 'provider' => 5]],
]);

it('reads a missing optional key as null', function () {
    $summary = IconSetSummary::fromArray(['prefix' => 'x']);

    expect($summary?->width)->toBeNull()
        ->and($summary?->provider)->toBeNull()
        ->and($summary?->toArray())->toBe(['prefix' => 'x']);
});

it('drops a root value of a type the summary cannot hold instead of throwing', function () {
    $summary = IconSetInfoSummaryFinder::summarize('x', [
        'icons' => [], 'aliases' => [], 'width' => true, 'height' => 24, 'lastModified' => [1], 'provider' => 5,
    ]);

    expect($summary->toArray())->toBe(['prefix' => 'x', 'height' => 24]);
});

it('serialises to json as its array form', function () {
    $summary = new IconSetSummary('x', width: 24);

    expect(json_encode($summary))->toBe('{"prefix":"x","width":24}');
});
