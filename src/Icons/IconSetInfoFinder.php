<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Icons;

use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconSetInfoFinder as IconSetInfoFinderContract;
use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetResolver as IconSetResolverContract;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSet;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetLayout;
use pcrov\JsonReader\Exception as JsonReaderException;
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

        if (! is_string($info['prefix'] ?? null)) {
            $info['prefix'] = $prefix;
        }

        /** @var TIconSetInfo $info */
        return $info;
    }

    /**
     * Streams the info out of the set: the whole `info.json` for Split, the top-level `info` key for Combined.
     *
     * A Split set may ship without `info.json`, or with one that does not parse. Its icons still render,
     * so it reports no info rather than failing.
     *
     * @return array<array-key, mixed>
     */
    protected function readInfo(IconSet $set): array
    {
        if (! is_file($set->infoFile)) {
            return [];
        }

        $reader = new JsonReader;

        try {
            $reader->open($set->infoFile);
            $info = $set->layout === IconSetLayout::Split ? $this->readRoot($reader) : $this->readTopLevelInfo($reader);
        } catch (JsonReaderException) {
            return [];
        } finally {
            $reader->close();
        }

        return is_array($info) ? $info : [];
    }

    /**
     * Reads the whole document, or null when the file is empty.
     *
     * @throws JsonReaderException When the file cannot be read or does not parse.
     */
    protected function readRoot(JsonReader $reader): mixed
    {
        return $reader->read() ? $reader->value() : null;
    }

    /**
     * Reads the `info` key of the root object, or null when it has none.
     *
     * An icon or alias may be named `info` too, so a match deeper than the root's own keys is skipped.
     *
     * @throws JsonReaderException When the file cannot be read or does not parse.
     */
    protected function readTopLevelInfo(JsonReader $reader): mixed
    {
        while ($reader->read('info')) {
            if ($reader->depth() === 1) {
                return $reader->value();
            }
        }

        return null;
    }
}
