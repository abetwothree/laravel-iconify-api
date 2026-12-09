<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\IconCollections;

use AbeTwoThree\LaravelIconifyApi\Data\IconSetInfo;
use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconSetInfoFinder as IconSetInfoFinderContract;

class CollectionInfo
{
    public function __construct(
        protected IconSetInfoFinderContract $iconSetInfoFinder,
    ) {}

    /**
     * Reads the info of one icon set.
     */
    public function get(string $prefix): IconSetInfo
    {
        return $this->iconSetInfoFinder->find($prefix);
    }
}
