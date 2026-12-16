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
        if (! $this->keepsLogMarks()) {
            return true;
        }

        return Cache::store($this->store)->add($this->logMarkKey($key), true, $seconds);
    }

    /**
     * Drops a claimed mark, so the next call may write the line that this one failed to write.
     */
    public function releaseLogMark(string $key): void
    {
        if ($this->keepsLogMarks()) {
            Cache::store($this->store)->forget($this->logMarkKey($key));
        }
    }

    /**
     * Whether the package's cache store keeps the marks that hold back repeated log lines.
     */
    protected function keepsLogMarks(): bool
    {
        // A `null` driver store fails every add(), which would hold back every line forever.
        return $this->store !== '' && ! Cache::store($this->store)->getStore() instanceof NullStore;
    }

    /**
     * Builds the cache key of the mark for a log line's repeat key.
     */
    protected function logMarkKey(string $key): string
    {
        return $this->boundedKey("{$this->cachePrefix}:log:".hash('sha256', $key));
    }
}
