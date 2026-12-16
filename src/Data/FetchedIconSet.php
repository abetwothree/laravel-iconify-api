<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Data;

use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconFinder;

/**
 * @phpstan-import-type TIconSetData from IconFinder
 */
final readonly class FetchedIconSet
{
    /**
     * Holds the icon set data fetched from the remote hosts and the summary built from its root.
     *
     * @param  TIconSetData  $data
     */
    public function __construct(
        public array $data,
        public IconSetSummary $summary,
    ) {}
}
