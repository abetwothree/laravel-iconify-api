<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Icons;

use AbeTwoThree\LaravelIconifyApi\Data\FoundIcons;
use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconFinder as IconFinderContract;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetNotFoundException;
use AbeTwoThree\LaravelIconifyApi\IconSets\Remote\RemoteIconSets;

class RemoteFallbackIconFinder implements IconFinderContract
{
    /**
     * Wraps the local finder, and falls back to the remote hosts for a set no source holds.
     */
    public function __construct(
        protected IconFinderContract $inner,
        protected RemoteIconSets $remote,
    ) {}

    /** {@inheritDoc} */
    public function find(string $prefix, array $icons): FoundIcons
    {
        try {
            return $this->inner->find($prefix, $icons);
        } catch (IconSetNotFoundException $notFound) {
            // Returned as is: the remote layer already cached what it should, and its not_found stays uncached.
            return $this->remote->find($prefix, $icons, $notFound);
        }
    }
}
