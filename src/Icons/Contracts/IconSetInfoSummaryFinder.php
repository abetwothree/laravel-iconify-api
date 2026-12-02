<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Icons\Contracts;

use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetNotFoundException;

/**
 * The dimensions and `lastModified` are copied verbatim out of the icon set's JSON root,
 * which this package does not validate or coerce, so they are declared as wide as what a
 * file can actually hold. See the note on `TIconSetData` in the IconFinder contract.
 *
 * @phpstan-type TIconSetInfoSummary = array{
 *      prefix: string,
 *      lastModified?: int|float|string,
 *      left?: int|float|string,
 *      top?: int|float|string,
 *      width?: int|float|string,
 *      height?: int|float|string,
 *      provider?: string,
 * }
 */
interface IconSetInfoSummaryFinder
{
    /**
     * Reads the root properties of an icon set that every icon set response carries.
     *
     * @return TIconSetInfoSummary
     *
     * @throws IconSetNotFoundException When no configured source holds the set.
     */
    public function find(string $prefix): array;
}
