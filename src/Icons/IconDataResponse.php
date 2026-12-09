<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Icons;

use AbeTwoThree\LaravelIconifyApi\Data\FoundIcons;
use AbeTwoThree\LaravelIconifyApi\Data\IconEntry;
use AbeTwoThree\LaravelIconifyApi\Data\IconResponse;
use AbeTwoThree\LaravelIconifyApi\Data\IconSetSummary;
use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconFinder as IconFinderContract;
use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconSetInfoSummaryFinder as IconSetInfoSummaryFinderContract;
use AbeTwoThree\LaravelIconifyApi\Icons\Support\IconifySvgBuilder;

/**
 * @phpstan-import-type TIcons from IconFinderContract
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
     * Builds the response for the requested names: the set's root summary over every found entry.
     *
     * @param  array<int, string>  $icons
     */
    public function get(string $prefix, array $icons): IconResponse
    {
        // Icons first: a remote set's summary is cached while its icons are fetched, saving a round trip.
        $foundIcons = $this->iconFinder->find($prefix, $icons);
        $iconSetInfo = $this->iconSetInfoSummaryFinder->find($prefix);

        return $this->flattenIconResponse($iconSetInfo, $foundIcons);
    }

    /**
     * Merges every found entry under the set's root summary.
     */
    protected function flattenIconResponse(IconSetSummary $summary, FoundIcons $found): IconResponse
    {
        $icons = [];
        $aliases = [];
        $notFound = [];

        // array_replace() keeps an icon named `24`, which PHP keys as an int, where array_merge() would renumber it.
        foreach ($found as $entry) {
            $aliases = array_replace($aliases, $entry->aliases);
            $icons = array_replace($icons, $this->iconsUnderRoot($entry, $summary));
            $notFound = array_merge($notFound, $entry->notFound);
        }

        return new IconResponse($summary, $icons, $aliases, $notFound);
    }

    /**
     * Returns an entry's icons, giving each the dimensions its entry was found under where the root would differ.
     *
     * A remote cache key has no set version, so a cached entry can outlive a change to the set's root. Aliases need
     * nothing: they inherit from their parent icon, which is in the same entry.
     *
     * @return TIcons
     */
    protected function iconsUnderRoot(IconEntry $entry, IconSetSummary $summary): array
    {
        $icons = $entry->icons;

        if ($entry->defaults === null) {
            return $icons;
        }

        $root = $summary->toArray();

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
