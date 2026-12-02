<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\IconSets\Sources;

use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetSource;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSet;
use AbeTwoThree\LaravelIconifyApi\IconSets\Sources\Concerns\ReadsIconSetFolders;

class NpmIconSetsSource implements IconSetSource
{
    use ReadsIconSetFolders;

    public const string NAME = 'npm-icon-sets';

    /**
     * @param  string  $path  The `node_modules` folder holding `@iconify-json/{prefix}` packages.
     */
    public function __construct(protected string $path) {}

    /**
     * Finds a set installed as its own `@iconify-json/{prefix}` npm package.
     */
    public function find(string $prefix): ?IconSet
    {
        if (! $this->isSafePrefix($prefix)) {
            return null;
        }

        $folder = $this->scopeFolder().'/'.$prefix;

        return $this->splitSet(
            $folder,
            $prefix,
            self::NAME,
            is_file($folder.'/icons.json') ? $this->packageVersion($folder.'/package.json', $folder.'/icons.json') : null,
        );
    }

    /**
     * Lists the installed `@iconify-json` packages that hold an `icons.json`.
     *
     * @return list<string>
     */
    public function prefixes(): array
    {
        return $this->splitSetPrefixes($this->scopeFolder());
    }

    /**
     * The folder holding every `@iconify-json` package.
     */
    protected function scopeFolder(): string
    {
        return $this->path.'/@iconify-json';
    }
}
