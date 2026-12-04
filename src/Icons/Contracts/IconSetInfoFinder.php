<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Icons\Contracts;

use AbeTwoThree\LaravelIconifyApi\Data\IconSetInfo;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetNotFoundException;

/**
 * The info is read from the set's JSON, which this package does not validate, so `IconSetInfo` holds whatever
 * the file holds. Its `prefix` is the requested one when the set names none as a string.
 */
interface IconSetInfoFinder
{
    /**
     * Reads an icon set's info, adding its `prefix` when the set does not name one as a string.
     *
     * @throws IconSetNotFoundException When no configured source holds the set.
     */
    public function find(string $prefix): IconSetInfo;
}
