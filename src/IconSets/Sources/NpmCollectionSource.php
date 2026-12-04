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
     * Memoised collection version; sources live as long as the scoped resolver, so this is per request.
     */
    protected ?string $collectionVersion = null;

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

        return $this->combinedSet($file, $prefix, self::NAME, version: $this->collectionVersion());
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
     * The `@iconify/json` version from its package.json, or null so each set falls back to its modified time.
     */
    protected function collectionVersion(): ?string
    {
        if ($this->collectionVersion === null) {
            $version = $this->readJsonFile($this->packageFolder().'/package.json')['version'] ?? null;
            $this->collectionVersion = is_string($version) ? $version : '';
        }

        return $this->collectionVersion === '' ? null : $this->collectionVersion;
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
