<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Icons\Contracts;

use AbeTwoThree\LaravelIconifyApi\Data\IconSetSummary;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetNotFoundException;

interface IconSetInfoSummaryFinder
{
    /**
     * Reads the root properties of an icon set that every icon set response carries.
     *
     * @throws IconSetNotFoundException When no configured source holds the set.
     */
    public function find(string $prefix): IconSetSummary;
}
