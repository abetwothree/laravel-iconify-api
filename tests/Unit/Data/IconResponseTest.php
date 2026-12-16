<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\Data\IconResponse;
use AbeTwoThree\LaravelIconifyApi\Data\IconSetSummary;

it('puts the summary first, then icons, aliases and not_found', function () {
    $response = new IconResponse(new IconSetSummary('x', width: 24), ['a' => ['body' => 'b']], [], []);

    expect(json_encode($response))
        ->toBe('{"prefix":"x","width":24,"icons":{"a":{"body":"b"}},"aliases":[],"not_found":[]}');
});

it('keeps empty aliases and not_found in the array form', function () {
    expect((new IconResponse(new IconSetSummary('x')))->toArray())
        ->toBe(['prefix' => 'x', 'icons' => [], 'aliases' => [], 'not_found' => []]);
});
