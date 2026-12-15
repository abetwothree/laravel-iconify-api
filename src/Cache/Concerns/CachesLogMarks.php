<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Cache\Concerns;

use Illuminate\Cache\NullStore;
use Illuminate\Support\Facades\Cache;

trait CachesLogMarks
{
    /**
     * Claims the mark that holds back a repeat of a log line, returning whether this call was the one that wrote it.
     *
     * Without a store that keeps writes, nothing can be remembered, so every claim succeeds. The key has three
     * segments, so it never equals a set's keys, which have four or more.
     */
    public function claimLogMark(string $key, int $seconds): bool
    {
        // A `null` driver store fails every add(), which would hold back every line forever.
        if ($this->store === '' || Cache::store($this->store)->getStore() instanceof NullStore) {
            return true;
        }

        $markKey = $this->boundedKey("{$this->cachePrefix}:log:".hash('sha256', $key));

        return Cache::store($this->store)->add($markKey, true, $seconds);
    }
}
