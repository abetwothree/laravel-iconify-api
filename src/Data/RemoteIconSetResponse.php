<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Data;

use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconFinder;

/**
 * @phpstan-import-type TIconSetData from IconFinder
 */
final readonly class RemoteIconSetResponse
{
    /**
     * Holds the icon set data a remote host returned and the host that answered the first batch.
     *
     * @param  TIconSetData  $data
     */
    public function __construct(
        public string $host,
        public array $data,
    ) {}
}
