<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Tests\Fixtures\Sources;

use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetSource;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSet;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetLayout;

class FixedIconSetSource implements IconSetSource
{
    /**
     * Keeps the config entry it was built from.
     *
     * @param  array<array-key, mixed>  $options
     */
    public function __construct(public array $options) {}

    /**
     * Answers for any prefix listed in the `prefixes` option.
     */
    public function find(string $prefix): ?IconSet
    {
        return in_array($prefix, $this->prefixes(), true)
            ? new IconSet($prefix, IconSetLayout::Combined, '/fixed.json', '/fixed.json', 'fixed', '1')
            : null;
    }

    /**
     * Lists the prefixes from the `prefixes` option.
     *
     * @return list<string>
     */
    public function prefixes(): array
    {
        $prefixes = $this->options['prefixes'] ?? [];

        return is_array($prefixes) ? array_values(array_filter($prefixes, is_string(...))) : [];
    }
}
