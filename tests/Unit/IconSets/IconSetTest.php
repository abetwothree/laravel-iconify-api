<?php

declare(strict_types=1);

it('derives a short cache token from the source and version', function () {
    expect(fakeIconSet(version: '1.2.3')->cacheToken())
        ->toBe(substr(hash('sha256', "npm-icon-sets\0".'1.2.3'), 0, 16))
        ->toMatch('/^[0-9a-f]{16}$/');
});

it('changes the token when the version or the source changes', function () {
    $base = fakeIconSet();

    expect(fakeIconSet(version: '1.0.1')->cacheToken())->not->toBe($base->cacheToken())
        ->and(fakeIconSet(source: 'composer-icon-sets')->cacheToken())->not->toBe($base->cacheToken());
});
