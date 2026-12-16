<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Data;

final readonly class IconName
{
    /**
     * Holds the provider, prefix and name parsed from an icon name such as `@provider:prefix:name`.
     */
    public function __construct(
        public string $provider,
        public string $prefix,
        public string $name,
    ) {}
}
