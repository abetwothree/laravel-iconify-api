<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\IconCollections;

use AbeTwoThree\LaravelIconifyApi\Data\IconSetInfo;
use AbeTwoThree\LaravelIconifyApi\Facades\LaravelIconifyApi as LaravelIconifyApiFacade;
use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconSetInfoFinder as IconSetInfoFinderContract;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetNotFoundException;

class CollectionsInfo
{
    public function __construct(
        protected IconSetInfoFinderContract $iconSetInfoFinder,
    ) {}

    /**
     * Reads the info of every listed set, skipping a prefix a custom source lists but cannot find.
     *
     * A digits-only prefix becomes an int key, so read the prefix from `IconSetInfo::$prefix`, not the key.
     *
     * @return array<array-key, IconSetInfo>
     */
    public function get(): array
    {
        $data = [];
        foreach (LaravelIconifyApiFacade::prefixes() as $prefix) {
            try {
                $data[$prefix] = $this->iconSetInfoFinder->find($prefix);
            } catch (IconSetNotFoundException) {
                continue;
            }
        }

        return $data;
    }
}
