<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Tests\Fixtures\Composer;

use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\InstalledPackages;

class FakeInstalledPackages implements InstalledPackages
{
    /**
     * Holds the fake packages to report, keyed by package name.
     *
     * @param  array<string, array{path: string, version: string, type: string}>  $packages
     */
    public function __construct(protected array $packages) {}

    /**
     * Gives the configured install path, or null for an unknown package.
     */
    public function installPath(string $package): ?string
    {
        return $this->packages[$package]['path'] ?? null;
    }

    /**
     * Gives the configured version, or null for an unknown package.
     */
    public function version(string $package): ?string
    {
        return $this->packages[$package]['version'] ?? null;
    }

    /**
     * Gives the configured version, or null for an unknown package.
     */
    public function prettyVersion(string $package): ?string
    {
        return $this->packages[$package]['version'] ?? null;
    }

    /**
     * Lists the fake packages of one type, sorted and without duplicates.
     *
     * @return list<string>
     */
    public function packagesOfType(string $type): array
    {
        $names = [];

        foreach ($this->packages as $name => $package) {
            if ($package['type'] === $type) {
                $names[] = $name;
            }
        }

        $names = array_values(array_unique($names));
        sort($names, SORT_STRING);

        return $names;
    }
}
