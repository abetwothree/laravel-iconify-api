<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Icons;

use AbeTwoThree\LaravelIconifyApi\Data\FoundIcons;
use AbeTwoThree\LaravelIconifyApi\Data\IconEntry;
use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconFinder as IconFinderContract;
use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconSetInfoSummaryFinder as IconSetInfoSummaryFinderContract;
use AbeTwoThree\LaravelIconifyApi\Icons\Support\IconifySvgBuilder;

/**
 * @phpstan-import-type TIconSetInfoSummary from IconSetInfoSummaryFinderContract
 * @phpstan-import-type TIcons from IconFinderContract
 * @phpstan-import-type TAliases from IconFinderContract
 * @phpstan-import-type TNotFound from IconFinderContract
 *
 * @phpstan-type TIconResponse = array{
 *      prefix: string,
 *      lastModified?: int|float|string,
 *      left?: int|float|string,
 *      top?: int|float|string,
 *      width?: int|float|string,
 *      height?: int|float|string,
 *      provider?: string,
 *      aliases: TAliases,
 *      icons: TIcons,
 *      not_found?: TNotFound,
 * }
 */
class IconDataResponse
{
    /**
     * The dimensions an icon reads from its set's root, with the built-in value that applies when neither sets one.
     *
     * Mirrors defaultIconDimensions, packages/utils/src/icon/defaults.ts.
     *
     * @var array<string, int>
     */
    protected const DEFAULT_DIMENSIONS = ['left' => 0, 'top' => 0, 'width' => 16, 'height' => 16];

    public function __construct(
        protected IconFinderContract $iconFinder,
        protected IconSetInfoSummaryFinderContract $iconSetInfoSummaryFinder,
    ) {}

    /**
     * @param  array<int, string>  $icons
     * @return TIconResponse
     */
    public function get(string $prefix, array $icons): array
    {
        // Icons first: a remote set's summary is cached while its icons are fetched, saving a round trip.
        $foundIcons = $this->iconFinder->find($prefix, $icons);
        $iconSetInfo = $this->iconSetInfoSummaryFinder->find($prefix);

        return $this->flattenIconResponse($iconSetInfo, $foundIcons);
    }

    /**
     * Merges every found entry under the set's root summary.
     *
     * @param  TIconSetInfoSummary  $iconSetInfo
     * @return TIconResponse
     */
    protected function flattenIconResponse(array $iconSetInfo, FoundIcons $found): array
    {
        $root = $iconSetInfo;
        $iconSetInfo['icons'] = [];
        $iconSetInfo['aliases'] = [];
        $iconSetInfo['not_found'] = [];

        // array_replace() keeps an icon named `24`, which PHP keys as an int, where array_merge() would renumber it.
        foreach ($found as $entry) {
            $iconSetInfo['aliases'] = array_replace($iconSetInfo['aliases'], $entry->aliases);
            $iconSetInfo['icons'] = array_replace($iconSetInfo['icons'], $this->iconsUnderRoot($entry, $root));
            $iconSetInfo['not_found'] = array_merge($iconSetInfo['not_found'], $entry->notFound);
        }

        return $iconSetInfo;
    }

    /**
     * Returns an entry's icons, giving each the dimensions its entry was found under where the root would differ.
     *
     * A remote cache key has no set version, so a cached entry can outlive a change to the set's root. Aliases need
     * nothing: they inherit from their parent icon, which is in the same entry.
     *
     * @param  TIconSetInfoSummary  $root
     * @return TIcons
     */
    protected function iconsUnderRoot(IconEntry $entry, array $root): array
    {
        $icons = $entry->icons;

        if ($entry->defaults === null) {
            return $icons;
        }

        foreach (self::DEFAULT_DIMENSIONS as $property => $default) {
            // Read as IconifySvgBuilder reads them, so 24, 24.0 and "24" agree and a local set's entry never changes.
            $own = IconifySvgBuilder::safeNumber($entry->defaults[$property] ?? null, $default);

            if ((float) $own === (float) IconifySvgBuilder::safeNumber($root[$property] ?? null, $default)) {
                continue;
            }

            foreach ($icons as $name => $icon) {
                if (! array_key_exists($property, $icon)) {
                    $icons[$name][$property] = $own;
                }
            }
        }

        return $icons;
    }
}
