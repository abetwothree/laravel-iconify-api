<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\IconSets;

use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\InstalledPackages;
use Composer\InstalledVersions;

class ComposerInstalledPackages implements InstalledPackages
{
    /**
     * Resolves the real install path, or null for a missing package, a metapackage or a dangling path.
     */
    public function installPath(string $package): ?string
    {
        if (! InstalledVersions::isInstalled($package)) {
            return null;
        }

        $path = InstalledVersions::getInstallPath($package);

        if ($path === null) {
            return null;
        }

        $real = realpath($path);

        return $real === false ? null : $real;
    }

    /**
     * Joins the pretty version and the reference, so a reinstall at the same tag still changes the version.
     */
    public function version(string $package): ?string
    {
        if (! InstalledVersions::isInstalled($package)) {
            return null;
        }

        $version = InstalledVersions::getPrettyVersion($package);

        if ($version === null) {
            return null;
        }

        $reference = InstalledVersions::getReference($package);

        return $reference === null || $reference === '' ? $version : $version.'@'.$reference;
    }

    /**
     * Gives the pretty version alone, or null when the package is not installed.
     */
    public function prettyVersion(string $package): ?string
    {
        return InstalledVersions::isInstalled($package) ? InstalledVersions::getPrettyVersion($package) : null;
    }

    /**
     * Lists the installed package names of one type, each once and sorted.
     *
     * @return list<string>
     */
    public function packagesOfType(string $type): array
    {
        $names = array_values(array_unique(InstalledVersions::getInstalledPackagesByType($type)));
        sort($names, SORT_STRING);

        return $names;
    }
}
