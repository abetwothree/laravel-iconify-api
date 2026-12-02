<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Cache\Concerns;

use Illuminate\Support\Facades\Cache;

trait BoundsCacheKeys
{
    /**
     * Bytes of a whole cache key, the store's own prefix included, before it is hashed.
     *
     * Memcached caps a key at 250 bytes and the `database` store keeps keys in a
     * `varchar(255)`. A long `cache_key_prefix`, store prefix or icon set prefix, or a
     * long name sent in a request, could otherwise pass either limit and fail the write.
     */
    protected const MAX_CACHE_KEY_BYTES = 250;

    /**
     * The key as written, or `{cache_key_prefix}:h:{hash}` when the store prefix would push it past the limit.
     *
     * The hash covers the whole key, so each key that needs one gets its own. After the
     * cache prefix the hashed form has two segments and every written key at least four,
     * so the two cannot meet.
     */
    protected function boundedKey(string $key): string
    {
        $storePrefix = Cache::store($this->store)->getStore()->getPrefix();

        return strlen($storePrefix.$key) <= self::MAX_CACHE_KEY_BYTES ? $key : "{$this->cachePrefix}:h:".hash('sha256', $key);
    }
}
