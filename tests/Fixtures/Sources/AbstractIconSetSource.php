<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Tests\Fixtures\Sources;

use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetSource;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSet;

abstract class AbstractIconSetSource implements IconSetSource
{
    /**
     * Never reached: the class is abstract, so the container cannot build it.
     */
    public function find(string $prefix): ?IconSet
    {
        return null;
    }
}
