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

        $folder = $this->path.'/'.$prefix;
        $file = $this->path.'/'.$prefix.'.json';

        // Editing info.json alone must bust cached info, so the version follows both files. Times count to the
        // second, so an edit within the second the set was cached keeps the old entries until a cache:clear.
        return $this->splitSet($folder, $prefix, self::NAME, version: $this->locatedVersion($folder.'/icons.json', $folder.'/info.json'))
            ?? $this->combinedSet($file, $prefix, self::NAME, version: $this->locatedVersion($file));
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

    /**
     * Versions a set by its files' modified times and by where its icons file is.
     *
     * Every path source shares one source name, so without the location two folders, or a folder and a file,
     * serving one prefix at the same modified times would share cache entries. Package sources leave the
     * location out on purpose: a deploy into a fresh release folder must not empty their caches.
     */
    protected function locatedVersion(string $iconsFile, string ...$others): string
    {
        return $this->modifiedTimeVersion($iconsFile, ...$others).'@'.$iconsFile;
    }
}
