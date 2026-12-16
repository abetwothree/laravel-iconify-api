<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\IconSets\Contracts;

interface InstalledPackages
{
    /**
     * Gives the absolute install path of a Composer package, or null when it is not installed.
     */
    public function installPath(string $package): ?string;

    /**
     * Gives "{prettyVersion}@{reference}" (or "{prettyVersion}" without a reference), or null when not installed.
     */
    public function version(string $package): ?string;

    /**
     * Gives the pretty version alone, or null when the package is not installed.
     */
    public function prettyVersion(string $package): ?string;

    /**
     * Lists the installed packages of a Composer package type, sorted and without duplicates.
     *
     * @return list<string>
     */
    public function packagesOfType(string $type): array;
}
