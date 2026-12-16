<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\Facades\LaravelIconifyApi;

use function AbeTwoThree\LaravelIconifyApi\icon as namespacedIcon;

use AbeTwoThree\LaravelIconifyApi\Icons\IconSvgRenderer;
use AbeTwoThree\LaravelIconifyApi\Tests\Fixtures\Enums\FixtureIcon;
use AbeTwoThree\LaravelIconifyApi\Tests\Fixtures\Enums\FixtureIntIcon;
use IconifySet\Heroicons;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;

$intBackedMessage = FixtureIntIcon::class."::One is backed by an int. Icon enums must be backed by a 'prefix:name' string.";

it('renders a string-backed enum through every entry point', function () {
    $expected = icon('heroicons:clock');

    expect($expected)->toContain('<svg ')
        ->and(icon(FixtureIcon::Clock))->toBe($expected)
        ->and(namespacedIcon(FixtureIcon::Clock))->toBe($expected)
        ->and(LaravelIconifyApi::icon(FixtureIcon::Clock))->toBe($expected)
        ->and(app(IconSvgRenderer::class)->render(FixtureIcon::Clock))->toBe($expected);
});

it('renders an enum passed to the blade component', function () {
    $expected = Blade::render('<x-icon name="heroicons:clock" />', [], true);

    expect($expected)->toContain('<svg ')
        ->and(Blade::render('<x-icon :name="$icon" />', ['icon' => FixtureIcon::Clock], true))->toBe($expected);
});

it('renders the enum shipped by an iconify-set package', function () {
    expect(icon(Heroicons::Clock))->toBe(icon('heroicons:clock'));
});

it('rejects an int-backed enum', function () use ($intBackedMessage) {
    expect(fn () => icon(FixtureIntIcon::One))
        ->toThrow(InvalidArgumentException::class, $intBackedMessage);
});

it('rejects an int-backed enum passed to the blade component', function () use ($intBackedMessage) {
    // Blade wraps whatever a component throws in a ViewException, so the original is its previous.
    $thrown = null;

    try {
        Blade::render('<x-icon :name="$icon" />', ['icon' => FixtureIntIcon::One], true);
    } catch (ViewException $exception) {
        $thrown = $exception->getPrevious();
    }

    expect($thrown)->toBeInstanceOf(InvalidArgumentException::class)
        ->and($thrown?->getMessage())->toBe($intBackedMessage);
});
