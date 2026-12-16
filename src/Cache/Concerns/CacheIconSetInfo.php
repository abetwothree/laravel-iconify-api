<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Cache\Concerns;

use AbeTwoThree\LaravelIconifyApi\Data\IconSetInfo;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSet;
use Illuminate\Support\Facades\Cache;

trait CacheIconSetInfo
{
    /**
     * Reads a set's cached info, or null when none is cached or the stored value is malformed.
     */
    public function getIconSetInfo(IconSet $set): ?IconSetInfo
    {
        return IconSetInfo::fromArray(Cache::store($this->store)->get($this->iconSetInfoKey($set)));
    }

    /**
     * Caches a set's info in its array form, because a store may refuse to hold objects.
     */
    public function setIconSetInfo(IconSet $set, IconSetInfo $info): void
    {
        $this->putFound($this->iconSetInfoKey($set), $info->toArray());
    }

    /**
     * Icon set metadata lives under a `meta:` segment that no icon name can address.
     * See CachesIcons::iconKey(). A key too long for the store is hashed whole, like an icon key.
     */
    protected function iconSetInfoKey(IconSet $set): string
    {
        return $this->boundedKey("{$this->cachePrefix}:{$set->prefix}:{$set->cacheToken()}:meta:info");
    }
}
