<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Cache\Concerns;

use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconSetInfoFinder as IconSetInfoFinderContract;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSet;
use Illuminate\Support\Facades\Cache;

/**
 * @phpstan-import-type TIconSetInfo from IconSetInfoFinderContract
 */
trait CacheIconSetInfo
{
    /**
     * @return TIconSetInfo|null
     */
    public function getIconSetInfo(IconSet $set): ?array
    {
        /** @var TIconSetInfo|null $data */
        $data = Cache::store($this->store)->get($this->iconSetInfoKey($set));

        if (! is_array($data)) {
            return null;
        }

        return $data;
    }

    /**
     * @param  TIconSetInfo  $iconSetInfo
     */
    public function setIconSetInfo(IconSet $set, array $iconSetInfo): void
    {
        $this->putFound($this->iconSetInfoKey($set), $iconSetInfo);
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
