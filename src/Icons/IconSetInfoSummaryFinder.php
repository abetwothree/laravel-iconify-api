<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Icons;

use AbeTwoThree\LaravelIconifyApi\Data\IconSetSummary;
use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconFinder as IconFinderContract;
use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconSetInfoSummaryFinder as IconSetInfoSummaryFinderContract;
use AbeTwoThree\LaravelIconifyApi\Icons\Support\IconDataResolver;
use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetResolver as IconSetResolverContract;

/**
 * @phpstan-import-type TIconSetData from IconFinderContract
 */
class IconSetInfoSummaryFinder implements IconSetInfoSummaryFinderContract
{
    /**
     * Takes the resolver that locates each icon set's files.
     */
    public function __construct(
        protected IconSetResolverContract $resolver
    ) {}

    /**
     * Builds the icon set summary from icon set data already decoded in memory.
     *
     * Mirrors `propsToCopy` in packages/utils/src/icon-set/get-icons.ts:8-10: the dimensions plus `provider`.
     * Dropping `left`/`top` makes a client rebuild the wrong viewBox for any set with a negative origin.
     *
     * @param  array<array-key, mixed>  $content
     */
    public static function summarize(string $prefix, array $content): IconSetSummary
    {
        // A hand-authored set may leave out either key. Upstream drops a missing prefix; falling back to the
        // requested one is this package's choice. lastModified is copied only when truthy, as upstream does.
        $lastModified = $content['lastModified'] ?? null;
        $provider = $content['provider'] ?? null;

        // A value its field cannot hold is dropped, where upstream copies it: the set stays servable.
        return new IconSetSummary(
            prefix: is_string($content['prefix'] ?? null) ? $content['prefix'] : $prefix,
            lastModified: IconDataResolver::truthy($lastModified) ? self::number($lastModified) : null,
            left: self::number($content['left'] ?? null),
            top: self::number($content['top'] ?? null),
            width: self::number($content['width'] ?? null),
            height: self::number($content['height'] ?? null),
            provider: is_string($provider) ? $provider : null,
        );
    }

    /** {@inheritDoc} */
    public function find(string $prefix): IconSetSummary
    {
        $file = $this->resolver->resolve($prefix)->iconsFile;

        /** @var TIconSetData $content */
        $content = json_decode((string) file_get_contents($file), true);

        return self::summarize($prefix, $content);
    }

    /**
     * Keeps a value a summary number can hold, and turns anything else into null.
     */
    private static function number(mixed $value): int|float|string|null
    {
        return is_int($value) || is_float($value) || is_string($value) ? $value : null;
    }
}
