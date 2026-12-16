<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Cache\Concerns;

use Illuminate\Support\Facades\Cache;

trait BoundsCacheKeys
{
    /**
     * Longest key, store prefix included: memcached caps keys at 250 bytes, the `database` store at `varchar(255)`.
     */
    protected const MAX_CACHE_KEY_BYTES = 250;

    /**
     * Returns the key, or `{cache_key_prefix}:h:{sha256}` when the store prefix would push it past the limit.
     *
     * Its two segments never equal a written key's four or more. It fits while both prefixes total 183 bytes or less.
     */
    protected function boundedKey(string $key): string
    {
        $storePrefix = Cache::store($this->store)->getStore()->getPrefix();

        return strlen($storePrefix.$key) <= self::MAX_CACHE_KEY_BYTES ? $key : "{$this->cachePrefix}:h:".hash('sha256', $key);
    }
}
