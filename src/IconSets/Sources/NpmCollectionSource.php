<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\IconSets\Sources;

use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetSource;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSet;
use AbeTwoThree\LaravelIconifyApi\IconSets\Sources\Concerns\ReadsIconSetFolders;

class NpmCollectionSource implements IconSetSource
{
    use ReadsIconSetFolders;

    public const string NAME = 'npm-collection';

    /**
     * @param  string  $path  The `node_modules` folder holding the `@iconify/json` package.
     */
    public function __construct(protected string $path) {}

    /**
     * Finds a set in the full `@iconify/json` collection.
     */
    public function find(string $prefix): ?IconSet
    {
        if (! $this->isSafePrefix($prefix)) {
            return null;
        }

        $file = $this->jsonFolder().'/'.$prefix.'.json';

        return $this->combinedSet(
            $file,
            $prefix,
            self::NAME,
            is_file($file) ? $this->packageVersion($this->packageFolder().'/package.json', $file) : null,
        );
    }

    /**
     * Lists every set in the `@iconify/json` collection.
     *
     * @return list<string>
     */
    public function prefixes(): array
    {
        return $this->jsonFilePrefixes($this->jsonFolder());
    }

    /**
     * The `@iconify/json` package folder.
     */
    protected function packageFolder(): string
    {
        return $this->path.'/@iconify/json';
    }

    /**
     * The folder holding one `{prefix}.json` file per set.
     */
    protected function jsonFolder(): string
    {
        return $this->packageFolder().'/json';
    }
}
