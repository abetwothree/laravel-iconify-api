<?php

declare(strict_types=1);

beforeEach(function () {
    config()->set('iconify-api.cache_store', null);
});

it('tests loading an icon', function (string $route) {
    $response = test()->get(route($route, ['set' => 'mdi-light', 'icons' => 'home']));
    $response->assertStatus(200);

    $response->assertJsonStructure([
        'prefix',
        'lastModified',
        'aliases',
        'width',
        'height',
        'icons' => [
            'home' => [
                'body',
            ],
        ],
    ]);
})->with([
    ['iconify-api.set-icons-json.show'],
    ['iconify-api.set-json.show'],
]);

it('tests loading multiple icons', function (string $route) {
    $response = test()->get(route($route, ['set' => 'bytesize', 'icons' => 'activity,alert,bad-icon']));
    $response->assertStatus(200);
    $response->assertJsonStructure([
        'prefix',
        'lastModified',
        'aliases',
        'width',
        'height',
        'icons' => [
            'activity' => [
                'body',
            ],
            'alert' => [
                'body',
            ],
        ],
        'not_found',
    ]);

    expect($response->json('not_found'))->toBe(['bad-icon']);
})->with([
    ['iconify-api.set-icons-json.show'],
    ['iconify-api.set-json.show'],
]);

it('tests loading icons returns multiple not found icons', function (string $route) {
    $response = test()->get(route($route, ['set' => 'bytesize', 'icons' => 'activity,missing-one,missing-two']));
    $response->assertStatus(200);

    $response->assertJsonStructure([
        'prefix',
        'lastModified',
        'aliases',
        'width',
        'height',
        'icons' => [
            'activity' => [
                'body',
            ],
        ],
        'not_found',
    ]);

    expect($response->json('not_found'))->toBe(['missing-one', 'missing-two']);
})->with([
    ['iconify-api.set-icons-json.show'],
    ['iconify-api.set-json.show'],
]);

it('returns the icon set root offsets so clients build the right viewBox', function (string $route) {
    $response = test()->get(route($route, ['set' => 'jam', 'icons' => 'home']));
    $response->assertStatus(200);

    expect($response->json())->toMatchArray([
        'prefix' => 'jam',
        'left' => -2,
        'top' => -2,
        'width' => 24,
        'height' => 24,
    ]);
})->with([
    ['iconify-api.set-icons-json.show'],
    ['iconify-api.set-json.show'],
]);

it('tests getting an error if icons are not specified', function (string $route) {
    $response = test()->get(route($route, ['set' => 'mdi-light']));
    $response->assertStatus(404);

    $response->assertJsonStructure([
        'error',
    ]);
})->with([
    ['iconify-api.set-icons-json.show'],
    ['iconify-api.set-json.show'],
]);

it('rejects an icons parameter that is not a string', function (string $route) {
    $response = test()->get(route($route, ['set' => 'mdi', 'icons' => ['home', 'account']]));

    $response->assertStatus(400);

    expect($response->json('error'))->toBe('The icons parameter must be a comma separated string');
})->with([
    ['iconify-api.set-icons-json.show'],
    ['iconify-api.set-json.show'],
]);

it('answers with an icon whose name is a number under that name', function (string $route, string $store) {
    config()->set('iconify-api.cache_store', $store);
    $root = temporaryDirectory();
    writeSplitSet($root, 'nums', ['24' => ['body' => '<g/>'], 'a' => ['body' => '<path/>']]);
    useIconSources([['source' => 'path', 'path' => $root]]);

    $response = test()->get(route($route, ['set' => 'nums', 'icons' => 'a,24']));

    $response->assertOk();
    expect(array_keys($response->json('icons')))->toBe(['a', 24])
        ->and($response->json('icons.24.body'))->toBe('<g/>');
})->with([
    ['iconify-api.set-icons-json.show'],
    ['iconify-api.set-json.show'],
])->with([
    'cached' => 'array',
    'uncached' => '',
]);

it('answers and renders for a set whose root holds a value the summary cannot', function (string $route) {
    $root = temporaryDirectory();
    writeSplitSet($root, 'odd', ['a' => ['body' => '<path/>']]);
    file_put_contents($root.'/odd/icons.json', json_encode([
        'prefix' => 'odd', 'width' => true, 'height' => 24, 'icons' => ['a' => ['body' => '<path/>']], 'aliases' => [],
    ], JSON_THROW_ON_ERROR));
    useIconSources([['source' => 'path', 'path' => $root]]);

    $response = test()->get(route($route, ['set' => 'odd', 'icons' => 'a']));

    $response->assertOk();
    expect($response->json())->not->toHaveKey('width')
        ->and($response->json('height'))->toBe(24)
        ->and(icon('odd:a'))->toContain('<path/>');
})->with([
    ['iconify-api.set-icons-json.show'],
    ['iconify-api.set-json.show'],
]);
