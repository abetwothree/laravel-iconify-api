<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Cache\Concerns;

use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconSetInfoSummaryFinder as IconSetInfoSummaryFinderContract;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSet;
use Illuminate\Support\Facades\Cache;

/**
 * @phpstan-import-type TIconSetInfoSummary from IconSetInfoSummaryFinderContract
 */
trait CacheIconSetInfoSummary
{
    /**
     * @return TIconSetInfoSummary|null
     */
    public function getIconSetInfoSummary(IconSet $set): ?array
    {
        /** @var TIconSetInfoSummary|null $data */
        $data = Cache::store($this->store)->get($this->iconSetInfoSummaryKey($set));

        if (! is_array($data)) {
            return null;
        }

        return $data;
    }

    /**
     * @param  TIconSetInfoSummary  $iconSetSummary
     */
    public function setIconSetInfoSummary(IconSet $set, array $iconSetSummary): void
    {
        $this->putFound($this->iconSetInfoSummaryKey($set), $iconSetSummary);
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
