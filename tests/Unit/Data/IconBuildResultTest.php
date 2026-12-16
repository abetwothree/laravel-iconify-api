<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\Data\IconBuildResult;
use AbeTwoThree\LaravelIconifyApi\Icons\Support\IconifySvgBuilder;

it('serialises a build result exactly as build() returned its array', function () {
    $result = (new IconifySvgBuilder)->build(['body' => '<path/>', 'width' => 24, 'height' => 24], ['height' => '1em']);

    expect($result)->toBeInstanceOf(IconBuildResult::class)
        ->and(array_keys($result->toArray()))->toBe(['attributes', 'viewBox', 'body'])
        ->and(array_keys($result->attributes))->toBe(['viewBox', 'width', 'height'])
        ->and(json_encode($result))->toBe(json_encode($result->toArray()));
});
