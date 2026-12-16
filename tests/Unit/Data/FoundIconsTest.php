<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\Data\FoundIcons;
use AbeTwoThree\LaravelIconifyApi\Data\IconEntry;

it('keeps an icon named 24 through merge and iterates it under a string key', function () {
    $merged = (new FoundIcons(['24' => IconEntry::missing('24')]))
        ->merge(new FoundIcons(['star' => IconEntry::missing('star'), '24' => new IconEntry(['24' => ['body' => 'b']])]));

    // Collected by hand: iterator_to_array() would turn the yielded '24' back into an int key.
    $names = [];
    foreach ($merged as $name => $entry) {
        $names[] = $name;
    }

    expect($names)->toBe(['24', 'star'])
        ->and($merged->get('24')?->isFound())->toBeTrue()
        ->and($merged)->toHaveCount(2)
        ->and((new FoundIcons)->isEmpty())->toBeTrue();
});

it('serialises to json as its array form', function () {
    $found = new FoundIcons(['a' => IconEntry::missing('a')]);

    expect(json_encode($found))->toBe(json_encode($found->toArray()))
        ->and(json_encode($found->toArray()))->toBe('{"a":{"icons":[],"aliases":[],"not_found":["a"]}}');
});

it('returns null for a name it does not hold', function () {
    expect((new FoundIcons)->get('nope'))->toBeNull();
});
