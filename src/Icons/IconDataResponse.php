<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Icons;

use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconFinder as IconFinderContract;
use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconSetInfoSummaryFinder as IconSetInfoSummaryFinderContract;

/**
 * @phpstan-import-type TIconSetInfoSummary from IconSetInfoSummaryFinderContract
 * @phpstan-import-type TFoundIcons from IconFinderContract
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
     * @param  TIconSetInfoSummary  $iconSetInfo
     * @param  TFoundIcons  $icons
     * @return TIconResponse
     */
    protected function flattenIconResponse(array $iconSetInfo, array $icons): array
    {
        $iconSetInfo['icons'] = [];
        $iconSetInfo['aliases'] = [];
        $iconSetInfo['not_found'] = [];

        // array_merge() would renumber an icon named `24`, which PHP keys as an int.
        foreach ($icons as $icon) {
            $iconSetInfo['aliases'] = array_replace($iconSetInfo['aliases'], $icon['aliases']);
            $iconSetInfo['icons'] = array_replace($iconSetInfo['icons'], $icon['icons']);
            $iconSetInfo['not_found'] = array_merge($iconSetInfo['not_found'], ($icon['not_found'] ?? []));
        }

        return $iconSetInfo;
    }
}
