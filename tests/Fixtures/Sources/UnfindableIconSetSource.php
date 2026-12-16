<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Tests\Fixtures\Sources;

use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetSource;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSet;

class UnfindableIconSetSource implements IconSetSource
{
    /**
     * Keeps the config entry it was built from.
     *
     * @param  array<array-key, mixed>  $options
     */
    public function __construct(public array $options) {}

    /**
     * Never finds a set, even for a prefix it lists.
     */
    public function find(string $prefix): ?IconSet
    {
        return null;
    }

    /**
     * Lists the `prefixes` option verbatim.
     *
     * @return list<string>
     */
    public function prefixes(): array
    {
        $prefixes = $this->options['prefixes'] ?? [];

        return is_array($prefixes) ? array_values(array_filter($prefixes, is_string(...))) : [];
    }
}
