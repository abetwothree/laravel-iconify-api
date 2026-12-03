<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\IconSets\Contracts;

use AbeTwoThree\LaravelIconifyApi\IconSets\IconSet;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetNotFoundException;
use InvalidArgumentException;

interface IconSetResolver
{
    /**
     * Finds the set for a prefix in the first configured source that holds it.
     *
     * @throws IconSetNotFoundException When the prefix is unsafe or no source holds it.
     * @throws InvalidArgumentException When iconify-api.sources holds an entry that cannot be built.
     */
    public function resolve(string $prefix): IconSet;

    /**
     * Lists every safe prefix across all sources, each once, sorted as strings.
     *
     * @return list<string>
     *
     * @throws InvalidArgumentException When iconify-api.sources holds an entry that cannot be built.
     */
    public function prefixes(): array;
}
