<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Tests\Fixtures\Sources;

use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetSource;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSet;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetLayout;

class MislabelledIconSetSource implements IconSetSource
{
    /**
     * Keeps the config entry it was built from.
     *
     * @param  array<array-key, mixed>  $options
     */
    public function __construct(public array $options) {}

    /**
     * Answers every prefix with a set carrying the `returns` option as its prefix.
     */
    public function find(string $prefix): ?IconSet
    {
        $returns = $this->options['returns'] ?? $prefix;

        return new IconSet(is_string($returns) ? $returns : $prefix, IconSetLayout::Combined, '/x.json', '/x.json', 'mislabelled', '1');
    }

    /**
     * Lists nothing.
     *
     * @return list<string>
     */
    public function prefixes(): array
    {
        return [];
    }
}
