<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Icons;

use AbeTwoThree\LaravelIconifyApi\Data\IconSetSummary;
use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconSetInfoSummaryFinder as IconSetInfoSummaryFinderContract;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetNotFoundException;
use AbeTwoThree\LaravelIconifyApi\IconSets\Remote\RemoteIconSets;

class RemoteFallbackIconSetInfoSummaryFinder implements IconSetInfoSummaryFinderContract
{
    /**
     * Wraps the local summary finder, and falls back to the remote hosts for a set no source holds.
     */
    public function __construct(
        protected IconSetInfoSummaryFinderContract $inner,
        protected RemoteIconSets $remote,
    ) {}

    /** {@inheritDoc} */
    public function find(string $prefix): IconSetSummary
    {
        try {
            return $this->inner->find($prefix);
        } catch (IconSetNotFoundException $notFound) {
            return $this->remote->summary($prefix, $notFound);
        }
    }
}
