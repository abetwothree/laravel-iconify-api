<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Icons\Contracts;

use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetNotFoundException;

/**
 * The info is read verbatim from the set, and a set may ship none, so every key but `prefix` can be missing.
 *
 * @phpstan-type TIconSetInfo = array{
 *      prefix: string,
 *      name?: string,
 *      total?: int,
 *      version?: string,
 *      author?: array{
 *          name: string,
 *          url: string,
 *      },
 *      license?: array{
 *          title: string,
 *          spdx: string,
 *          url: string,
 *      },
 *      height?: int,
 *      category?: string,
 *      tags?: array<int,string>,
 *      palette?: bool,
 *      samples?: array<int,string>,
 * }
 */
interface IconSetInfoFinder
{
    /**
     * Reads an icon set's info, adding its `prefix` when the set does not name one.
     *
     * @return TIconSetInfo
     *
     * @throws IconSetNotFoundException When no configured source holds the set.
     */
    public function find(string $prefix): array;
}
