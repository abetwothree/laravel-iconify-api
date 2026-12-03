<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Icons\Contracts;

use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetNotFoundException;

/**
 * Shapes for the icon set data this package reads and the responses it returns.
 *
 * The scalar unions on `TIconSetData` and `TIconDefaults` are deliberately wide. An icon
 * set is unvalidated JSON and nothing between `json_decode()` and the renderer coerces
 * it, so a root written `{"width": "24", "rotate": "1", "hFlip": 1}` is handed back
 * verbatim. Narrowing these would promise a type nothing enforces.
 *
 * `TIcon.body` is optional and `mixed` for the same reason, and `IconFinder` checks it before trusting it.
 *
 * The root carries every property in `defaultIconProps`
 * (packages/utils/src/icon-set/validate-basic.ts:12-17) and `IconFinder` reads all of
 * them, `rotate`/`hFlip`/`vFlip` included.
 *
 * `TIcons`, `TAliases` and `TFoundIcons` are keyed by icon name, and PHP stores a name such as `24` as an int key.
 *
 * @phpstan-type TIcon = array{
 *     body?:mixed,
 *     left?:int|float,
 *     top?:int|float,
 *     width?:int|float,
 *     height?:int|float,
 *     rotate?:int|float|string,
 *     hFlip?:bool,
 *     vFlip?:bool,
 *     hidden?:bool,
 * }
 * @phpstan-type TIcons = array<array-key, TIcon>
 * @phpstan-type TAlias = array{
 *     parent: string,
 *     rotate?:int|float|string,
 *     hFlip?:bool,
 *     vFlip?:bool,
 *     left?:int,
 *     top?:int,
 *     width?:int,
 *     height?:int,
 *     hidden?:bool,
 * }
 * @phpstan-type TAliases = array<array-key, TAlias>
 * @phpstan-type TNotFound = array<int, string>
 * @phpstan-type TIconSetData = array{
 *      prefix?: int|float|string|null,
 *      lastModified?: int|float|string|null,
 *      icons: TIcons,
 *      aliases: TAliases,
 *      left?: int|float|string|null,
 *      top?: int|float|string|null,
 *      width?: int|float|string|null,
 *      height?: int|float|string|null,
 *      rotate?: int|float|string|null,
 *      hFlip?: bool|int|float|string|null,
 *      vFlip?: bool|int|float|string|null,
 *      provider?: string|null,
 * }
 * @phpstan-type TIconDefaults = array{
 *      left?:int|float|string,
 *      top?:int|float|string,
 *      width?:int|float|string,
 *      height?:int|float|string,
 *      rotate?:int|float|string,
 *      hFlip?:bool|int|float|string,
 *      vFlip?:bool|int|float|string,
 * }
 * @phpstan-type TIconData = array{
 *      icons: TIcons,
 *      aliases: TAliases,
 *      defaults?: TIconDefaults,
 *      not_found?: TNotFound,
 * }
 * @phpstan-type TFoundIcons = array<array-key, TIconData>
 */
interface IconFinder
{
    /**
     * Finds each named icon in a set, with the aliases it needs, or lists it under `not_found`.
     *
     * @param  array<int, string>  $icons
     * @return TFoundIcons
     *
     * @throws IconSetNotFoundException When no configured source holds the set.
     */
    public function find(string $prefix, array $icons): array;
}
