<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Data;

final readonly class InstalledIconSetPackage
{
    /**
     * Holds an installed `iconify-set` package's name, install path and icon set prefix.
     */
    public function __construct(
        public string $package,
        public string $path,
        public string $prefix,
    ) {}
}
