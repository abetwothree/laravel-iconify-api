<?php

declare(strict_types=1);

// Analysed by PHPStan, never executed. Analysis fails if an entry point is renamed or
// removed. Larastan forwards facade calls, so IconFacadeTest pins the facade's @method
// tag separately.

use AbeTwoThree\LaravelIconifyApi\Components\Icon;
use AbeTwoThree\LaravelIconifyApi\Facades\LaravelIconifyApi;
use AbeTwoThree\LaravelIconifyApi\Icons\IconSvgRenderer;
use IconifySet\Heroicons;

echo LaravelIconifyApi::icon('mdi:home', ['class' => 'w-6']);
echo icon('mdi:home', ['class' => 'w-6']);
echo AbeTwoThree\LaravelIconifyApi\icon('mdi:home');
echo iconify_svg('mdi:home');

echo LaravelIconifyApi::icon(Heroicons::Clock);
echo icon(Heroicons::Clock);
echo AbeTwoThree\LaravelIconifyApi\icon(Heroicons::Clock);
$component = new Icon(app(IconSvgRenderer::class), Heroicons::Clock);
