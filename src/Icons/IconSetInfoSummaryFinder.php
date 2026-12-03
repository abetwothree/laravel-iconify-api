<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Icons;

use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconFinder as IconFinderContract;
use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconSetInfoSummaryFinder as IconSetInfoSummaryFinderContract;
use AbeTwoThree\LaravelIconifyApi\Icons\Support\IconDataResolver;
use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetResolver as IconSetResolverContract;

/**
 * @phpstan-import-type TIconSetData from IconFinderContract
 * @phpstan-import-type TIconSetInfoSummary from IconSetInfoSummaryFinderContract
 */
class IconSetInfoSummaryFinder implements IconSetInfoSummaryFinderContract
{
    /**
     * Icon set root properties copied verbatim onto an icon set response.
     *
     * Mirrors `propsToCopy` in packages/utils/src/icon-set/get-icons.ts:8-10 —
     * the keys of `defaultIconDimensions` plus `provider`. Dropping `left`/`top`
     * makes a client rebuild the wrong viewBox for any set with a negative origin.
     *
     * @var array<int, string>
     */
    protected const PROPS_TO_COPY = ['left', 'top', 'width', 'height', 'provider'];

    /**
     * Takes the resolver that locates each icon set's files.
     */
    public function __construct(
        protected IconSetResolverContract $resolver
    ) {}

    /**
     * Builds the icon set summary from icon set data already decoded in memory.
     *
     * @param  TIconSetData  $content
     * @return TIconSetInfoSummary
     */
    public static function summarize(string $prefix, array $content): array
    {
        // A hand-authored set may leave out either key. Upstream drops a missing prefix; falling back to the
        // requested one is this package's choice. lastModified is copied only when truthy, as upstream does.
        /** @var TIconSetInfoSummary $data */
        $data = ['prefix' => is_string($content['prefix'] ?? null) ? $content['prefix'] : $prefix];

        $lastModified = $content['lastModified'] ?? null;

        if (IconDataResolver::truthy($lastModified)) {
            $data['lastModified'] = $lastModified;
        }

        foreach (self::PROPS_TO_COPY as $property) {
            if (array_key_exists($property, $content) && $content[$property] !== null) {
                $data[$property] = $content[$property];
            }
        }

        return $data;
    }

    /** {@inheritDoc} */
    public function find(string $prefix): array
    {
        $file = $this->resolver->resolve($prefix)->iconsFile;

        /** @var TIconSetData $content */
        $content = json_decode((string) file_get_contents($file), true);

        return self::summarize($prefix, $content);
    }
}
