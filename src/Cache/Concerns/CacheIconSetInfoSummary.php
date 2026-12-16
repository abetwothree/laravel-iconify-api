<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Cache\Concerns;

use AbeTwoThree\LaravelIconifyApi\Data\IconSetSummary;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSet;
use Illuminate\Support\Facades\Cache;

trait CacheIconSetInfoSummary
{
    /**
     * Reads a set's cached summary, or null when none is cached or the stored value is malformed.
     */
    public function getIconSetInfoSummary(IconSet $set): ?IconSetSummary
    {
        return IconSetSummary::fromArray(Cache::store($this->store)->get($this->iconSetInfoSummaryKey($set)));
    }

    /**
     * Caches a set's summary in its array form, because a store may refuse to hold objects.
     */
    public function setIconSetInfoSummary(IconSet $set, IconSetSummary $summary): void
    {
        $this->putFound($this->iconSetInfoSummaryKey($set), $summary->toArray());
    }

    /**
     * Icon set metadata lives under a `meta:` segment that no icon name can address.
     * See CachesIcons::iconKey(). A key too long for the store is hashed whole, like an icon key.
     */
    protected function iconSetInfoSummaryKey(IconSet $set): string
    {
        return $this->boundedKey("{$this->cachePrefix}:{$set->prefix}:{$set->cacheToken()}:meta:summary");
    }
}
