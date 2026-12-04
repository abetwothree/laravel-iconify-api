<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\Data\RemotePrefixList;

it('reads back a prefix list in today\'s cached shape and rejects a malformed one', function (mixed $stored, bool $valid) {
    expect(RemotePrefixList::fromArray($stored)?->toArray())->toBe($valid ? $stored : null);
})->with([
    'today\'s shape' => [['prefixes' => ['mdi', 'lucide'], 'refresh_after' => 1700000000], true],
    'not a list' => [['prefixes' => ['a' => 'mdi'], 'refresh_after' => 1], false],
    'non-string prefix' => [['prefixes' => [5], 'refresh_after' => 1], false],
    'refresh_after not an int' => [['prefixes' => [], 'refresh_after' => '1'], false],
    'not an array' => ['mdi', false],
    'no prefixes' => [['refresh_after' => 1], false],
    'no refresh time' => [['prefixes' => ['mdi']], false],
]);

it('serialises to its array shape', function () {
    $list = new RemotePrefixList(['mdi'], 5);

    expect($list->jsonSerialize())->toBe(['prefixes' => ['mdi'], 'refresh_after' => 5])
        ->and(json_encode($list))->toBe('{"prefixes":["mdi"],"refresh_after":5}');
});
