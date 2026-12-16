<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Data;

final readonly class CachedIcons
{
    /**
     * Splits a cache lookup into the entries that were found and the names that must be fetched.
     *
     * @param  list<string>  $missing
     */
    public function __construct(
        public FoundIcons $found,
        public array $missing,
    ) {}
}
