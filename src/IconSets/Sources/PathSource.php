<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\IconSets\Sources;

use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetSource;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSet;
use AbeTwoThree\LaravelIconifyApi\IconSets\Sources\Concerns\ReadsIconSetFolders;

class PathSource implements IconSetSource
{
    use ReadsIconSetFolders;

    public const string NAME = 'path';

    /**
     * @param  string  $path  A plain folder of `{prefix}/icons.json` folders and `{prefix}.json` files.
     */
    public function __construct(protected string $path) {}

    /**
     * Finds a set in the folder, preferring the split layout over a combined file.
     */
    public function find(string $prefix): ?IconSet
    {
        if (! $this->isSafePrefix($prefix)) {
            return null;
        }

        return $this->splitSet($this->path.'/'.$prefix, $prefix, self::NAME)
            ?? $this->combinedSet($this->path.'/'.$prefix.'.json', $prefix, self::NAME);
    }

    /**
     * Lists split and combined sets, each prefix once.
     *
     * @return list<string>
     */
    public function prefixes(): array
    {
        return $this->canonicalPrefixes([
            ...$this->splitSetPrefixes($this->path),
            ...$this->jsonFilePrefixes($this->path),
        ]);
    }
}
