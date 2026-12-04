<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\Data\FoundIcons;
use AbeTwoThree\LaravelIconifyApi\Data\IconSetSummary;
use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconFinder;
use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconSetInfoSummaryFinder;
use AbeTwoThree\LaravelIconifyApi\Icons\IconDataResponse;

/**
 * Builds the API response for the requested names over finders that answer with fixed entries and a fixed root.
 *
 * @param  array<string, array<string, mixed>>  $entries  The finder's answer, keyed by requested name.
 * @param  array<string, mixed>  $root  The set summary.
 * @return array<string, mixed>
 */
function iconResponseOver(array $entries, array $root): array
{
    $found = foundIcons($entries);

    $finder = new class($found) implements IconFinder
    {
        /**
         * Holds the entries to answer with.
         */
        public function __construct(private readonly FoundIcons $found) {}

        /**
         * Answers with the held entries for any names.
         *
         * @param  array<int, string>  $icons
         */
        public function find(string $prefix, array $icons): FoundIcons
        {
            return $this->found;
        }
    };

    $summaryFinder = new class(IconSetSummary::fromArray($root) ?? throw new LogicException('Malformed summary.')) implements IconSetInfoSummaryFinder
    {
        /**
         * Holds the root to answer with.
         */
        public function __construct(private readonly IconSetSummary $root) {}

        /**
         * Answers with the held root for any prefix.
         */
        public function find(string $prefix): IconSetSummary
        {
            return $this->root;
        }
    };

    return (new IconDataResponse($finder, $summaryFinder))->get('remote', array_keys($entries))->toArray();
}

it('gives icons the dimension their entry was found under when the response root differs', function () {
    $response = iconResponseOver([
        'home' => ['icons' => ['home' => ['body' => '<g/>']], 'aliases' => [], 'defaults' => ['width' => 24, 'height' => 24]],
        'star' => ['icons' => ['star' => ['body' => '<g/>', 'width' => 20]], 'aliases' => [], 'defaults' => ['width' => 24, 'height' => 24]],
    ], ['prefix' => 'remote', 'width' => 32, 'height' => 24]);

    expect($response['width'])->toBe(32)
        ->and($response['icons'])->toBe([
            'home' => ['body' => '<g/>', 'width' => 24],
            'star' => ['body' => '<g/>', 'width' => 20],
        ]);
});

it('gives icons the built-in dimension when their entry had none and the response root has one', function () {
    $response = iconResponseOver([
        'home' => ['icons' => ['home' => ['body' => '<g/>']], 'aliases' => [], 'defaults' => []],
    ], ['prefix' => 'remote', 'left' => -2, 'width' => 24]);

    expect($response['icons'])->toBe(['home' => ['body' => '<g/>', 'left' => 0, 'width' => 16]]);
});

it('gives icons a root offset or fraction their entry was found under', function () {
    $response = iconResponseOver([
        'home' => ['icons' => ['home' => ['body' => '<g/>']], 'aliases' => [], 'defaults' => ['top' => -2, 'height' => 20.5]],
    ], ['prefix' => 'remote']);

    expect($response['icons'])->toBe(['home' => ['body' => '<g/>', 'top' => -2, 'height' => 20.5]]);
});

it('leaves aliases, and icons that set a dimension themselves, unchanged', function () {
    $response = iconResponseOver([
        'house' => [
            'icons' => ['home' => ['body' => '<g/>', 'width' => null]],
            'aliases' => ['house' => ['parent' => 'home']],
            'defaults' => ['width' => 24],
        ],
    ], ['prefix' => 'remote', 'width' => 32]);

    expect($response['icons'])->toBe(['home' => ['body' => '<g/>', 'width' => null]])
        ->and($response['aliases'])->toBe(['house' => ['parent' => 'home']]);
});

it('changes nothing when the entry reads the same dimensions as the response root', function (mixed $entryWidth, mixed $rootWidth) {
    $entries = [
        'home' => ['icons' => ['home' => ['body' => '<g/>']], 'aliases' => [], 'defaults' => ['width' => $entryWidth]],
        'gone' => ['icons' => [], 'aliases' => [], 'not_found' => ['gone']],
    ];

    expect(iconResponseOver($entries, ['prefix' => 'remote', 'width' => $rootWidth]))->toBe([
        'prefix' => 'remote',
        'width' => $rootWidth,
        'icons' => ['home' => ['body' => '<g/>']],
        'aliases' => [],
        'not_found' => ['gone'],
    ]);
})->with([
    'equal' => [24, 24],
    'int and float' => [24, 24.0],
    'numeric string and int' => ['24', 24],
    'unreadable and the built-in default' => ['wide', 16],
]);

it('changes nothing for an entry without defaults', function () {
    $response = iconResponseOver([
        'home' => ['icons' => ['home' => ['body' => '<g/>']], 'aliases' => []],
    ], ['prefix' => 'remote', 'width' => 32]);

    expect($response['icons'])->toBe(['home' => ['body' => '<g/>']]);
});
