<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\Tests\Fixtures\Sources\UnfindableIconSetSource;

it('tests loading the full collections', function () {
    $response = test()->get(route('iconify-api.collections.index'));
    $response->assertStatus(200);

    $response->assertJsonStructure([
        '*' => [
            'name',
            'total',
            'author',
            'license',
            'palette',
        ],
    ]);
});

it('tests loading full collection from individual sets', function () {
    useIconSources([['source' => 'npm-icon-sets', 'path' => nodeModulesPath()]]);

    $response = test()->get(route('iconify-api.collections.index'));
    $response->assertStatus(200);

    expect(array_keys($response->json()))->toBe(['heroicons', 'mdi']);

    $response->assertJsonStructure([
        '*' => [
            'name',
            'total',
            'author',
            'license',
            'palette',
        ],
    ]);
});

it('tests getting an error if no prefix is specified', function (string $prefix) {
    $response = test()->get(route('iconify-api.collections.show', ['prefix' => $prefix]));
    $response->assertStatus(200);

    $response->assertJsonStructure([
        'name',
        'total',
        'author',
        'license',
        'palette',
    ]);
})->with([
    ['mdi'],
    ['heroicons'],
    ['material-symbols'],
    ['codicon'],
]);

it('tests not passing a prefix and getting an exception', function () {
    $response = test()->get(route('iconify-api.collections.show'));
    $response->assertStatus(404);
});

it('rejects a prefix parameter that is not a string', function () {
    $response = test()->get(route('iconify-api.collections.show', ['prefix' => ['mdi']]));

    $response->assertStatus(400);

    expect($response->json('error'))->toBe('The prefix parameter must be a string');
});

it('skips a prefix a custom source lists but cannot find', function () {
    $root = temporaryDirectory();
    writeSplitSet($root, 'real');
    useIconSources([
        ['source' => 'path', 'path' => $root],
        ['source' => UnfindableIconSetSource::class, 'prefixes' => ['ghost']],
    ]);

    $response = test()->get(route('iconify-api.collections.index'));

    $response->assertOk();

    expect(array_keys($response->json()))->toBe(['real']);
});
