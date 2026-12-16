<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\IconSets;

use RuntimeException;

class IconSetNotFoundException extends RuntimeException
{
    /**
     * Builds the exception for a prefix no source could supply.
     */
    public static function forPrefix(string $prefix): self
    {
        return new self("Could not find the icons file for the set: {$prefix}");
    }
}
