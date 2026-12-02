<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\IconSets\Sources;

use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetSource;
use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\InstalledPackages;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSet;
use AbeTwoThree\LaravelIconifyApi\IconSets\Sources\Concerns\ReadsIconSetFolders;

class ComposerIconSetsSource implements IconSetSource
{
    use ReadsIconSetFolders;

    public const string NAME = 'composer-icon-sets';

    public const string PACKAGE_TYPE = 'iconify-set';

    /**
     * Memoised install paths and prefixes; sources live as long as the scoped resolver, so this is per request.
     *
     * @var list<array{package: string, path: string, prefix: string}>|null
     */
    protected ?array $installed = null;

    /**
     * Takes the Composer view of the installed packages.
     */
    public function __construct(protected InstalledPackages $packages) {}

    /**
     * Finds a set shipped as an `iconify-set/{prefix}` package, or as any package of type `iconify-set`.
     */
    public function find(string $prefix): ?IconSet
    {
        if (! $this->isSafePrefix($prefix)) {
            return null;
        }

        $direct = $this->setFor(self::PACKAGE_TYPE.'/'.$prefix, $prefix);

        if ($direct !== null) {
            return $direct;
        }

        foreach ($this->installed() as $entry) {
            $set = $entry['prefix'] === $prefix
                ? $this->splitSet($entry['path'], $prefix, self::NAME, version: $this->packages->version($entry['package']))
                : null;

            if ($set !== null) {
                return $set;
            }
        }

        return null;
    }

    /**
     * Lists the prefixes of every installed `iconify-set` package that holds an `icons.json`.
     *
     * @return list<string>
     */
    public function prefixes(): array
    {
        $prefixes = [];

        foreach ($this->installed() as $entry) {
            if (is_file($entry['path'].'/icons.json')) {
                $prefixes[] = $entry['prefix'];
            }
        }

        return $this->canonicalPrefixes($prefixes);
    }

    /**
     * Builds the set for one package, or null when it is not installed, holds no `icons.json`, or names another prefix.
     *
     * The prefix rule is the one `prefixes()` lists by, so a package `info.json` renames is found under its new name only.
     */
    protected function setFor(string $package, string $prefix): ?IconSet
    {
        $path = $this->packages->installPath($package);

        if ($path === null || $this->packagePrefix($package, $path) !== $prefix) {
            return null;
        }

        return $this->splitSet($path, $prefix, self::NAME, version: $this->packages->version($package));
    }

    /**
     * Reads every `iconify-set` package's install path and prefix once.
     *
     * @return list<array{package: string, path: string, prefix: string}>
     */
    protected function installed(): array
    {
        if ($this->installed !== null) {
            return $this->installed;
        }

        $installed = [];

        foreach ($this->packages->packagesOfType(self::PACKAGE_TYPE) as $package) {
            $path = $this->packages->installPath($package);

            if ($path !== null) {
                $installed[] = ['package' => $package, 'path' => $path, 'prefix' => $this->packagePrefix($package, $path)];
            }
        }

        return $this->installed = $installed;
    }

    /**
     * The prefix in a package's `info.json`, else the part of the package name after the vendor.
     */
    protected function packagePrefix(string $package, string $path): string
    {
        $prefix = $this->readJsonFile($path.'/info.json')['prefix'] ?? null;

        return is_string($prefix) && $prefix !== '' ? $prefix : substr($package, (int) strrpos($package, '/') + 1);
    }
}
