<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\IconSets\Sources\Concerns;

use AbeTwoThree\LaravelIconifyApi\IconSets\IconSet;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetLayout;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetResolver;
use Symfony\Component\Finder\Finder;

/**
 * Directory-level reading shared by every filesystem source. It holds no package layout: callers pass the paths.
 */
trait ReadsIconSetFolders
{
    /**
     * Reads the version from a package.json, or falls back to the modified time of a file.
     *
     * Never throws: a missing, unreadable or malformed package.json just means no version.
     */
    protected function packageVersion(string $packageJson, string $fallbackFile): string
    {
        $version = $this->readJsonFile($packageJson)['version'] ?? null;

        return is_string($version) && $version !== '' ? $version : $this->modifiedTimeVersion($fallbackFile);
    }

    /**
     * Reads a JSON file into an array, or null when it is missing, unreadable, malformed or not an object or list.
     *
     * @return array<mixed>|null
     */
    protected function readJsonFile(string $file): ?array
    {
        $contents = is_file($file) ? @file_get_contents($file) : false;
        $decoded = is_string($contents) ? json_decode($contents, true) : null;

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Versions files by the modified time of each, so editing any of them busts caches keyed on the version.
     *
     * Every time is kept, not only the latest: a file restored with an older timestamp still changes the version.
     */
    protected function modifiedTimeVersion(string $file, string ...$others): string
    {
        $times = array_map(static fn (string $path): int => @filemtime($path) ?: 0, [$file, ...$others]);

        return 'mtime:'.implode('-', $times);
    }

    /**
     * Rejects prefixes that could escape the source folder or carry control bytes.
     */
    protected function isSafePrefix(string $prefix): bool
    {
        return IconSetResolver::isSafePrefix($prefix);
    }

    /**
     * Lists the basenames of the `*.json` files directly in a directory, dot files included since `find()` accepts them.
     *
     * @return list<string>
     */
    protected function jsonFilePrefixes(string $directory): array
    {
        if (! is_dir($directory)) {
            return [];
        }

        $prefixes = [];

        foreach (Finder::create()->files()->ignoreDotFiles(false)->name(['*.json', '.*.json'])->depth(0)->in($directory) as $file) {
            $prefixes[] = $file->getBasename('.json');
        }

        return $this->canonicalPrefixes($prefixes);
    }

    /**
     * Lists the folders directly in a directory that hold an `icons.json`, dot folders included since `find()` accepts them.
     *
     * @return list<string>
     */
    protected function splitSetPrefixes(string $directory): array
    {
        if (! is_dir($directory)) {
            return [];
        }

        $prefixes = [];

        foreach (Finder::create()->directories()->ignoreDotFiles(false)->depth(0)->in($directory) as $folder) {
            if (is_file($folder->getPathname().'/icons.json')) {
                $prefixes[] = $folder->getFilename();
            }
        }

        return $this->canonicalPrefixes($prefixes);
    }

    /**
     * Builds a Split set from a folder, or returns null when the folder holds no `icons.json`.
     *
     * The version is `$version` when given, else from `$packageJson`, else the modified time of `icons.json`.
     */
    protected function splitSet(
        string $folder,
        string $prefix,
        string $source,
        ?string $packageJson = null,
        ?string $version = null,
    ): ?IconSet {
        $iconsFile = $folder.'/icons.json';

        if (! is_file($iconsFile)) {
            return null;
        }

        $version ??= $packageJson === null
            ? $this->modifiedTimeVersion($iconsFile)
            : $this->packageVersion($packageJson, $iconsFile);

        return new IconSet($prefix, IconSetLayout::Split, $iconsFile, $folder.'/info.json', $source, $version);
    }

    /**
     * Builds a Combined set from one `{prefix}.json` file, or returns null when it is missing.
     *
     * The version is `$version` when given, else from `$packageJson`, else the modified time of the file.
     */
    protected function combinedSet(
        string $file,
        string $prefix,
        string $source,
        ?string $packageJson = null,
        ?string $version = null,
    ): ?IconSet {
        if (! is_file($file)) {
            return null;
        }

        $version ??= $packageJson === null
            ? $this->modifiedTimeVersion($file)
            : $this->packageVersion($packageJson, $file);

        return new IconSet($prefix, IconSetLayout::Combined, $file, $file, $source, $version);
    }

    /**
     * Drops prefixes `find()` would reject, then sorts and removes duplicates.
     *
     * @param  list<string>  $prefixes
     * @return list<string>
     */
    protected function canonicalPrefixes(array $prefixes): array
    {
        return IconSetResolver::canonicalPrefixes($prefixes);
    }
}
