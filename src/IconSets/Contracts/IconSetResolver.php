<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\IconSets\Contracts;

use AbeTwoThree\LaravelIconifyApi\IconSets\IconSet;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetNotFoundException;

interface IconSetResolver
{
    /**
     * Finds the set for a prefix in the first configured source that holds it.
     *
     * @throws IconSetNotFoundException When the prefix is unsafe or no source holds it.
     */
    public function resolve(string $prefix): IconSet;

    /**
     * Lists every safe prefix across all sources, each once, sorted as strings.
     *
     * @return list<string>
     */
    public function prefixes(): array;
}
