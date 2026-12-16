<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\IconSets\Sources;

use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetSource;
use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\InstalledPackages;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSet;
use AbeTwoThree\LaravelIconifyApi\IconSets\Sources\Concerns\ReadsIconSetFolders;

class ComposerCollectionSource implements IconSetSource
{
    use ReadsIconSetFolders;

    public const string NAME = 'composer-collection';

    public const string PACKAGE = 'iconify/json';

    /**
     * Takes the Composer view of the installed packages.
     */
    public function __construct(protected InstalledPackages $packages) {}

    /**
     * Finds a set in the `iconify/json` Composer package.
     */
    public function find(string $prefix): ?IconSet
    {
        $folder = $this->jsonFolder();

        if ($folder === null || ! $this->isSafePrefix($prefix)) {
            return null;
        }

        return $this->combinedSet(
            $folder.'/'.$prefix.'.json',
            $prefix,
            self::NAME,
            version: $this->packages->version(self::PACKAGE),
        );
    }

    /**
     * Lists every set in the `iconify/json` package, or nothing when it is not installed.
     *
     * @return list<string>
     */
    public function prefixes(): array
    {
        $folder = $this->jsonFolder();

        return $folder === null ? [] : $this->jsonFilePrefixes($folder);
    }

    /**
     * The folder holding one `{prefix}.json` file per set, or null when the package is not installed.
     */
    protected function jsonFolder(): ?string
    {
        $path = $this->packages->installPath(self::PACKAGE);

        return $path === null ? null : $path.'/json';
    }
}
