<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Icons\Contracts;

use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetNotFoundException;

/**
 * The info is read from the set's JSON, which this package does not validate, so every key but `prefix` can be
 * missing and holds whatever the file holds. `prefix` is always a string: the requested one when the set names none.
 *
 * @phpstan-type TIconSetInfo = array{
 *      prefix: string,
 *      name?: mixed,
 *      total?: mixed,
 *      version?: mixed,
 *      author?: mixed,
 *      license?: mixed,
 *      height?: mixed,
 *      category?: mixed,
 *      tags?: mixed,
 *      palette?: mixed,
 *      samples?: mixed,
 * }
 */
interface IconSetInfoFinder
{
    /**
     * Reads an icon set's info, adding its `prefix` when the set does not name one as a string.
     *
     * @return TIconSetInfo
     *
     * @throws IconSetNotFoundException When no configured source holds the set.
     */
    public function find(string $prefix): array;
}
