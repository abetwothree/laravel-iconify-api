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

        foreach ($this->packages->packagesOfType(self::PACKAGE_TYPE) as $package) {
            if ($this->packagePrefix($package) === $prefix) {
                return $this->setFor($package, $prefix);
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

        foreach ($this->packages->packagesOfType(self::PACKAGE_TYPE) as $package) {
            $prefix = $this->packagePrefix($package);

            if ($this->setFor($package, $prefix) !== null) {
                $prefixes[] = $prefix;
            }
        }

        return $this->canonicalPrefixes($prefixes);
    }

    /**
     * Builds the set for one package, or null when it is not installed or holds no `icons.json`.
     */
    protected function setFor(string $package, string $prefix): ?IconSet
    {
        $path = $this->packages->installPath($package);

        if ($path === null) {
            return null;
        }

        return $this->splitSet($path, $prefix, self::NAME, version: $this->packages->version($package));
    }

    /**
     * The prefix in a package's `info.json`, else the part of the package name after the vendor.
     */
    protected function packagePrefix(string $package): string
    {
        $path = $this->packages->installPath($package);
        $contents = $path === null || ! is_file($path.'/info.json') ? false : @file_get_contents($path.'/info.json');
        $info = is_string($contents) ? json_decode($contents, true) : null;
        $prefix = is_array($info) ? ($info['prefix'] ?? null) : null;

        return is_string($prefix) && $prefix !== '' ? $prefix : substr($package, (int) strrpos($package, '/') + 1);
    }
}
