<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\IconSets\Contracts;

use AbeTwoThree\LaravelIconifyApi\IconSets\IconSet;

interface IconSetSource
{
    /**
     * Finds one icon set by prefix, or null when this source does not hold it.
     */
    public function find(string $prefix): ?IconSet;

    /**
     * Lists the prefixes this source holds, sorted and without duplicates.
     *
     * @return list<string>
     */
    public function prefixes(): array;
}
