<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Icons;

use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconSetInfoFinder as IconSetInfoFinderContract;
use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetResolver as IconSetResolverContract;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSet;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetLayout;
use pcrov\JsonReader\JsonReader;

/**
 * @phpstan-import-type TIconSetInfo from IconSetInfoFinderContract
 */
class IconSetInfoFinder implements IconSetInfoFinderContract
{
    /**
     * Takes the resolver that locates each icon set's files.
     */
    public function __construct(
        protected IconSetResolverContract $resolver,
    ) {}

    /** {@inheritDoc} */
    public function find(string $prefix): array
    {
        $info = $this->readInfo($this->resolver->resolve($prefix));

        if (! isset($info['prefix'])) {
            $info['prefix'] = $prefix;
        }

        /** @var TIconSetInfo $info */
        return $info;
    }

    /**
     * Streams the info out of the set: the whole `info.json` for Split, the `info` key for Combined.
     *
     * A Split set may ship without `info.json`. Its icons still render, so it reports no info rather than failing.
     *
     * @return array<array-key, mixed>
     */
    protected function readInfo(IconSet $set): array
    {
        if (! is_file($set->infoFile)) {
            return [];
        }

        $reader = new JsonReader;
        $reader->open($set->infoFile);

        try {
            $found = $set->layout === IconSetLayout::Split ? $reader->read() : $reader->read('info');
            $info = $found ? $reader->value() : null;
        } finally {
            $reader->close();
        }

        return is_array($info) ? $info : [];
    }
}
